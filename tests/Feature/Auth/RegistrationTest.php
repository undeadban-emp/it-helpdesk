<?php

namespace Tests\Feature\Auth;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Sign up with an Employee ID from DTRPayroll + OTP (preview mode shows the code). */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /** Runs step 1 and returns the code that preview mode flashed. */
    private function requestCode(string $employeeId = '1234'): string
    {
        $this->post(route('register.lookup'), ['employee_id' => $employeeId])
            ->assertRedirect(route('register'))
            ->assertSessionHasNoErrors();

        $code = session('otp_preview');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        return $code;
    }

    private function verifyCode(string $code)
    {
        return $this->post(route('register.verify'), ['code' => $code]);
    }

    private function account(array $overrides = [])
    {
        return $this->post(route('register.store'), array_merge([
            'username' => 'jdelacruz',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides));
    }

    public function test_sign_up_page_starts_at_the_employee_id_step()
    {
        $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/Signup')->where('step', 'id')->where('employee', null));
    }

    public function test_full_sign_up_flow_uses_payroll_name_office_and_phone()
    {
        $this->payrollEmployee();

        $code = $this->requestCode();

        // Step 2 shows a masked name and phone, and the code for the test-mode alert.
        $this->get('/register')->assertInertia(fn (Assert $page) => $page
            ->where('step', 'otp')
            ->where('employee.name', 'Juan D.')
            ->where('employee.phone', '0917 *** **67')
            ->where('employee.office', 'COMMISSION ON AUDIT')
            ->where('employee.designation', null));

        $this->verifyCode($code)->assertRedirect(route('register'))->assertSessionHasNoErrors();

        // Step 3 reveals the full record and suggests a username.
        $this->get('/register')->assertInertia(fn (Assert $page) => $page
            ->where('step', 'account')
            ->where('employee.name', 'Juan P. Dela Cruz')
            ->where('employee.username', 'jdelacruz')
            ->where('employee.email', 'juan@example.com'));

        $this->account(['name' => 'Hacker', 'office_code' => '10044', 'role' => 'admin'])
            ->assertRedirect(route('login', ['username' => 'jdelacruz']))
            ->assertSessionHas('status');

        $this->assertGuest();
        $user = User::where('username', 'jdelacruz')->first();
        $this->assertSame('1234', $user->employee_id);
        $this->assertSame('Juan P. Dela Cruz', $user->name);
        $this->assertSame('10062', $user->office_code);
        $this->assertSame('09171234567', $user->phone);
        $this->assertSame('requester', $user->role->value);

        // Then the user logs in normally.
        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_or_inactive_employee_is_rejected()
    {
        $this->payrollEmployee(['Employee_id' => '5555', 'isActive' => false]);

        $this->post(route('register.lookup'), ['employee_id' => '9999'])->assertSessionHasErrors('employee_id');
        $this->post(route('register.lookup'), ['employee_id' => '5555'])->assertSessionHasErrors('employee_id');
        $this->assertNull(session('otp_preview'));
    }

    public function test_employee_without_mobile_or_office_cannot_sign_up()
    {
        $this->payrollEmployee(['Employee_id' => '1111', 'ContactNumber' => null]);
        $this->payrollEmployee(['Employee_id' => '2222', 'ContactNumber' => '123-4567']);
        $this->payrollEmployee(['Employee_id' => '3333', 'OfficeCode' => '99999', 'OfficeCode2' => null]);

        foreach (['1111', '2222', '3333'] as $id) {
            $this->post(route('register.lookup'), ['employee_id' => $id])->assertSessionHasErrors('employee_id');
        }
    }

    public function test_office_comes_from_office_code2_with_fallback_to_office_code()
    {
        $codes = ['10044', '10062', '20019'];
        $office = fn (array $row) => (new Employee)->forceFill($row)->officeCode($codes);

        $this->assertSame('10062', $office(['OfficeCode' => '10044', 'OfficeCode2' => '10062']));
        $this->assertSame('10044', $office(['OfficeCode' => '10044', 'OfficeCode2' => null]));
        $this->assertSame('10044', $office(['OfficeCode' => '10044', 'OfficeCode2' => ' ']));
        $this->assertSame('10044', $office(['OfficeCode' => '10044', 'OfficeCode2' => '99999']));
        $this->assertNull($office(['OfficeCode' => '99999', 'OfficeCode2' => null]));
    }

    public function test_an_employee_can_only_have_one_account()
    {
        $this->payrollEmployee();
        User::factory()->create(['employee_id' => '1234']);

        $this->post(route('register.lookup'), ['employee_id' => '1234'])->assertSessionHasErrors('employee_id');
    }

    public function test_wrong_codes_are_limited()
    {
        $this->payrollEmployee();
        $code = $this->requestCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->verifyCode($wrong)->assertSessionHasErrors('code');
        }
        // Even the right code no longer works; a new one is needed.
        $this->verifyCode($code)->assertSessionHasErrors('code');

        $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('step', 'otp'));
    }

    public function test_expired_code_is_rejected_and_resend_waits()
    {
        $this->payrollEmployee();
        $code = $this->requestCode();

        // Resend is blocked for 60 seconds.
        $this->post(route('register.resend'))->assertSessionHasErrors('code');

        $this->travel(6)->minutes();
        $this->verifyCode($code)->assertSessionHasErrors('code');

        $this->post(route('register.resend'))->assertSessionHasNoErrors();
        $this->verifyCode(session('otp_preview'))->assertSessionHasNoErrors();
    }

    public function test_account_step_requires_a_verified_phone()
    {
        $this->payrollEmployee();
        $this->requestCode();

        $this->account()->assertRedirect(route('register'))->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('users', ['username' => 'jdelacruz']);
    }

    public function test_username_must_be_unique_and_valid()
    {
        $this->payrollEmployee();
        User::factory()->create(['username' => 'taken']);
        $this->verifyCode($this->requestCode());

        foreach (['taken', 'has space', 'ab', 'bad!chars'] as $bad) {
            $this->account(['username' => $bad])->assertSessionHasErrors('username');
        }
        $this->assertSame(0, User::where('employee_id', '1234')->count());
    }

    public function test_start_over_clears_the_progress()
    {
        $this->payrollEmployee();
        $this->requestCode();

        $this->post(route('register.restart'))->assertRedirect(route('register'));
        $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('step', 'id'));
    }

    public function test_phone_numbers_are_normalised()
    {
        foreach (['+63 917 123 4567' => '09171234567', '9181234567' => '09181234567', '(043) 123-4567 / 0919-123-4567' => '09191234567', '12345' => null] as $raw => $expected) {
            $employee = (new Employee)->forceFill(['ContactNumber' => $raw]);
            $this->assertSame($expected, $employee->mobileNumber(), $raw);
        }
    }

    public function test_payroll_employees_are_read_only()
    {
        $this->payrollEmployee();
        $this->expectException(\LogicException::class);
        Employee::findByEmployeeId('1234')->forceFill(['LastName' => 'X'])->save();
    }
}
