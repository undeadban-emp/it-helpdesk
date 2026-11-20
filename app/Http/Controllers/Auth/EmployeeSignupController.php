<?php

namespace App\Http\Controllers\Auth;

use App\Contracts\OtpSender;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeSignup;
use App\Support\OfficeDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign up with an Employee ID (replaces free self-registration):
 *   step "id"      → enter Employee ID
 *   step "otp"     → enter the code sent to the phone on file
 *   step "account" → choose username + password (name, office, phone come from payroll)
 * Progress is kept in the session under "signup".
 */
class EmployeeSignupController extends Controller
{
    private const SESSION = 'signup';

    public function __construct(private EmployeeSignup $signup) {}

    public function create(Request $request, OfficeDirectory $offices, OtpSender $sender): Response
    {
        $state = $request->session()->get(self::SESSION);
        $employee = $state ? Employee::findByEmployeeId($state['employee_id']) : null;
        if ($state && ! $employee) {
            $request->session()->forget(self::SESSION);
            $state = null;
        }

        $verified = $state && ($state['verified_at'] ?? null)
            && now()->lt(\Illuminate\Support\Carbon::parse($state['verified_at'])->addMinutes(config('helpdesk.otp.verified_minutes')));
        $step = ! $state ? 'id' : ($verified ? 'account' : 'otp');

        return Inertia::render('auth/Signup', [
            'step' => $step,
            'employee' => $employee ? [
                'employee_id' => trim($employee->Employee_id),
                // Full details only after the phone is verified.
                'name' => $verified ? $employee->fullName() : $employee->maskedName(),
                'designation' => $verified ? $employee->Designation : null,
                'office' => $offices->name($employee->officeCode($offices->codes())),
                'phone' => EmployeeSignup::maskPhone((string) $employee->mobileNumber()),
                'email' => $verified ? (strtolower(trim((string) $employee->Email)) ?: null) : null,
                'username' => $verified ? $this->signup->suggestUsername($employee) : null,
            ] : null,
            'otp' => $step === 'otp' ? [
                'resend_at' => $this->signup->resendAt($state['employee_id']),
                'expires_at' => $this->signup->expiresAt($state['employee_id']),
                'length' => config('helpdesk.otp.length'),
            ] : null,
            // Preview mode only: the code to show in an alert (flashed once, right after sending).
            'otpPreview' => $sender->showsCodeOnScreen() ? $request->session()->get('otp_preview') : null,
        ]);
    }

    /** Step 1: look up the Employee ID and send the first code. */
    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['employee_id' => ['required', 'string', 'max:8']],
            ['employee_id.required' => 'Enter your Employee ID.'],
        );

        // Slow down people guessing IDs.
        $key = 'signup-lookup:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['employee_id' => 'Too many tries. Please wait '.RateLimiter::availableIn($key).' seconds.']);
        }
        RateLimiter::hit($key, 60);

        $employee = $this->signup->find($data['employee_id']);
        $request->session()->put(self::SESSION, ['employee_id' => trim($employee->Employee_id)]);

        return $this->sendCode($request, $employee);
    }

    public function resend(Request $request): RedirectResponse
    {
        $employee = $this->pendingEmployee($request);

        return $this->sendCode($request, $employee);
    }

    /** Step 2: check the code. */
    public function verify(Request $request): RedirectResponse
    {
        $employee = $this->pendingEmployee($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:10']], ['code.required' => 'Enter the code we sent.']);

        $this->signup->verify($employee->Employee_id, $data['code']);
        $request->session()->put(self::SESSION.'.verified_at', now()->toIso8601String());

        return to_route('register')->with('success', 'Mobile number verified. Now choose your username and password.');
    }

    /** Step 3: create the account, then send the user to the login page. */
    public function store(Request $request): RedirectResponse
    {
        $employee = $this->pendingEmployee($request);
        $verifiedAt = $request->session()->get(self::SESSION.'.verified_at');
        if (! $verifiedAt || now()->gt(\Illuminate\Support\Carbon::parse($verifiedAt)->addMinutes(config('helpdesk.otp.verified_minutes')))) {
            $request->session()->forget(self::SESSION.'.verified_at');

            return to_route('register')->withErrors(['code' => 'Your verification expired. Please request a new code.']);
        }

        $request->merge([
            'username' => strtolower(trim((string) $request->input('username'))),
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
        ]);
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9._-]+$/', Rule::unique(User::class)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'username.regex' => 'Use only lowercase letters, numbers, dot, dash or underscore (no spaces).',
            'username.unique' => 'That username is already taken.',
            'email.unique' => 'That email is already used by another account.',
        ]);

        // Re-check (someone may have registered this ID in another tab).
        $employee = $this->signup->find($employee->Employee_id);
        $user = $this->signup->register($employee, $data['username'], $data['password'], $data['email']);

        $request->session()->forget(self::SESSION);

        return to_route('login', ['username' => $user->username])
            ->with('status', "Account created for {$user->name}. Log in with your username and password.");
    }

    /** "Not you?" / start over. */
    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return to_route('register');
    }

    private function sendCode(Request $request, Employee $employee): RedirectResponse
    {
        $code = $this->signup->sendCode($employee);

        $redirect = to_route('register')->with('success', 'We sent a code to '.EmployeeSignup::maskPhone($employee->mobileNumber()).'.');

        return app(OtpSender::class)->showsCodeOnScreen() ? $redirect->with('otp_preview', $code) : $redirect;
    }

    private function pendingEmployee(Request $request): Employee
    {
        $id = $request->session()->get(self::SESSION.'.employee_id');
        $employee = $id ? Employee::findByEmployeeId($id) : null;
        if (! $employee) {
            $request->session()->forget(self::SESSION);
            throw ValidationException::withMessages(['employee_id' => 'Please enter your Employee ID again.'])->redirectTo(route('register'));
        }

        return $employee;
    }
}
