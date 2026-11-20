<?php

namespace App\Services;

use App\Contracts\OtpSender;
use App\Models\Employee;
use App\Models\User;
use App\Support\OfficeDirectory;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-up with an Employee ID from DTRPayroll.dbo.Employees:
 *   1. find()      – the employee must be active, have a mobile number and an office, and no account yet
 *   2. sendCode()  – a one-time code goes to the phone on file
 *   3. verify()    – the code is checked (limited attempts, expires)
 *   4. register()  – the account is created with the payroll name, office and phone (role: requester)
 *
 * Codes are kept in the cache, hashed, keyed by Employee ID. Used by the web sign-up page;
 * the Android app can call the same methods later.
 */
class EmployeeSignup
{
    public function __construct(private OtpSender $sender, private OfficeDirectory $offices) {}

    /** Step 1. Throws a validation error (field "employee_id") when sign-up is not possible. */
    public function find(string $employeeId): Employee
    {
        $employeeId = trim($employeeId);
        $fail = fn (string $message) => throw ValidationException::withMessages(['employee_id' => $message]);

        $employee = $employeeId === '' ? null : Employee::findByEmployeeId($employeeId);
        if (! $employee || $employee->isActive === false) {
            $fail('We could not find an active employee with that ID. Check the number on your ID card.');
        }
        if (User::where('employee_id', trim($employee->Employee_id))->exists()) {
            $fail('This Employee ID already has an account. Log in, or use "Forgot password" if you cannot remember it.');
        }
        if ($employee->mobileNumber() === null) {
            $fail('No mobile number is on file for this Employee ID, so we cannot send a code. Please ask HR to update your record, or contact the IT office.');
        }
        if ($employee->officeCode($this->offices->codes()) === null) {
            $fail('Your office is not set in the payroll record. Please ask HR to update it, or contact the IT office.');
        }

        return $employee;
    }

    /**
     * Step 2. Creates and sends a new code. Returns the code (the controller only shows it
     * on screen when the sender allows it, i.e. preview mode).
     */
    public function sendCode(Employee $employee): string
    {
        $id = trim($employee->Employee_id);
        $config = config('helpdesk.otp');

        $existing = Cache::get($this->key($id));
        if ($existing && now()->lt(Carbon::parse($existing['resend_at']))) {
            $wait = (int) ceil(now()->diffInSeconds(Carbon::parse($existing['resend_at'])));
            throw ValidationException::withMessages(['code' => "Please wait {$wait} seconds before requesting a new code."]);
        }

        $limiterKey = 'signup-otp-sends:'.$id;
        if (RateLimiter::tooManyAttempts($limiterKey, $config['max_sends_per_hour'])) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);
            throw ValidationException::withMessages(['code' => "Too many codes requested. Try again in {$minutes} minutes."]);
        }
        RateLimiter::hit($limiterKey, 3600);

        $code = str_pad((string) random_int(0, 10 ** $config['length'] - 1), $config['length'], '0', STR_PAD_LEFT);
        Cache::put($this->key($id), [
            'hash' => $this->hash($id, $code),
            'expires_at' => now()->addMinutes($config['ttl_minutes'])->toIso8601String(),
            'resend_at' => now()->addSeconds($config['resend_seconds'])->toIso8601String(),
            'attempts' => 0,
        ], now()->addMinutes(max($config['ttl_minutes'], 60)));

        $this->sender->send($employee->mobileNumber(), $code, $employee->fullName());

        return $code;
    }

    /** Step 3. Throws a validation error (field "code") when the code is wrong or expired. */
    public function verify(string $employeeId, string $code): void
    {
        $id = trim($employeeId);
        $entry = Cache::get($this->key($id));
        $fail = fn (string $message) => throw ValidationException::withMessages(['code' => $message]);

        if (! $entry || now()->gt(Carbon::parse($entry['expires_at']))) {
            $fail('This code has expired. Tap "Resend code" to get a new one.');
        }
        if ($entry['attempts'] >= config('helpdesk.otp.max_attempts')) {
            $fail('Too many wrong codes. Tap "Resend code" to get a new one.');
        }
        if (! hash_equals($entry['hash'], $this->hash($id, preg_replace('/\D/', '', $code)))) {
            $entry['attempts']++;
            Cache::put($this->key($id), $entry, now()->addHour());
            $left = config('helpdesk.otp.max_attempts') - $entry['attempts'];
            $fail($left > 0 ? "That code is not correct. {$left} ".Str::plural('try', $left).' left.' : 'Too many wrong codes. Tap "Resend code" to get a new one.');
        }

        Cache::forget($this->key($id));
    }

    /** When the user may tap "Resend code" again (null = now). */
    public function resendAt(string $employeeId): ?string
    {
        return Cache::get($this->key(trim($employeeId)))['resend_at'] ?? null;
    }

    public function expiresAt(string $employeeId): ?string
    {
        return Cache::get($this->key(trim($employeeId)))['expires_at'] ?? null;
    }

    /** Step 4. Name, office and phone always come from payroll, never from the form. */
    public function register(Employee $employee, string $username, string $password, ?string $email): User
    {
        $user = User::create([
            'employee_id' => trim($employee->Employee_id),
            'name' => $employee->fullName(),
            'username' => $username,
            'email' => $email,
            'office_code' => $employee->officeCode($this->offices->codes()),
            'phone' => $employee->mobileNumber(),
            'password' => Hash::make($password),
        ]);

        event(new Registered($user));

        return $user;
    }

    /** "jdelacruz", or "jdelacruz2" if taken. */
    public function suggestUsername(Employee $employee): string
    {
        $base = Str::of(Str::ascii(mb_substr(trim((string) $employee->FirstName), 0, 1).trim((string) $employee->LastName)))
            ->lower()->replaceMatches('/[^a-z0-9]/', '')->limit(26, '')->toString();
        $base = strlen($base) >= 3 ? $base : 'user'.trim($employee->Employee_id);

        $candidate = $base;
        for ($n = 2; User::where('username', $candidate)->exists(); $n++) {
            $candidate = $base.$n;
        }

        return $candidate;
    }

    /** "0917 *** **67" */
    public static function maskPhone(string $phone): string
    {
        return substr($phone, 0, 4).' *** **'.substr($phone, -2);
    }

    private function key(string $employeeId): string
    {
        return 'signup-otp:'.$employeeId;
    }

    private function hash(string $employeeId, string $code): string
    {
        return hash_hmac('sha256', $employeeId.'|'.$code, (string) config('app.key'));
    }
}
