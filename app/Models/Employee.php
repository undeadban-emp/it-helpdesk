<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Employee record from the existing DTRPayroll database (dbo.Employees).
 * Read-only, and only the few columns the helpdesk needs are ever selected
 * (the table also holds salary, IDs and other personal data we must not load).
 *
 * @property string $Employee_id
 * @property string $FirstName
 * @property string $MiddleName
 * @property string $LastName
 * @property string|null $Suffix
 * @property string|null $OfficeCode
 * @property string|null $OfficeCode2
 * @property string|null $Designation
 * @property string|null $ContactNumber
 * @property string|null $Email
 * @property bool|null $isActive
 */
class Employee extends Model
{
    /** The only columns we read. */
    public const COLUMNS = ['Employee_id', 'FirstName', 'MiddleName', 'LastName', 'Suffix', 'OfficeCode', 'OfficeCode2', 'Designation', 'ContactNumber', 'Email', 'isActive'];

    protected $connection = 'dtr_payroll';

    protected $table = 'Employees';

    protected $primaryKey = 'Employee_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['isActive' => 'boolean'];
    }

    protected static function booted(): void
    {
        $block = fn () => throw new LogicException('DTRPayroll employees are read-only.');

        static::creating($block);
        static::updating($block);
        static::deleting($block);
    }

    /** Look up one employee by ID, selecting only the safe columns. */
    public static function findByEmployeeId(string $employeeId): ?self
    {
        return static::query()->select(self::COLUMNS)->where('Employee_id', trim($employeeId))->first();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('isActive', true);
    }

    /** "Juan P. Dela Cruz Jr." */
    public function fullName(): string
    {
        $middle = trim((string) $this->MiddleName);
        $parts = [
            trim((string) $this->FirstName),
            $middle !== '' ? mb_strtoupper(mb_substr($middle, 0, 1)).'.' : null,
            trim((string) $this->LastName),
            trim((string) $this->Suffix) ?: null,
        ];

        return $this->titleCase(implode(' ', array_filter($parts)));
    }

    /** "Juan D." — shown before the OTP is verified, so an ID alone doesn't reveal the full name. */
    public function maskedName(): string
    {
        $last = trim((string) $this->LastName);

        return $this->titleCase(trim((string) $this->FirstName)).($last !== '' ? ' '.mb_strtoupper(mb_substr($last, 0, 1)).'.' : '');
    }

    /**
     * The employee's office: OfficeCode2 first, falling back to OfficeCode when OfficeCode2
     * is blank or (if $knownCodes is given) not an existing office.
     *
     * @param  list<string>|null  $knownCodes  valid DTRPayroll.dbo.Office codes
     */
    public function officeCode(?array $knownCodes = null): ?string
    {
        foreach ([$this->OfficeCode2, $this->OfficeCode] as $candidate) {
            $code = trim((string) $candidate);
            if ($code !== '' && ($knownCodes === null || in_array($code, $knownCodes, true))) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Mobile number in local format (09XXXXXXXXX), or null when the record has no usable number.
     * Accepts "0917 123 4567", "+63 917 123 4567", "639171234567", "9171234567".
     */
    public function mobileNumber(): ?string
    {
        // A record may hold several numbers ("0917..., 0918..."): take the first mobile one.
        foreach (preg_split('/[\/,;]| or /i', (string) $this->ContactNumber) as $candidate) {
            $digits = preg_replace('/\D/', '', $candidate);
            if (str_starts_with($digits, '63') && strlen($digits) === 12) {
                $digits = '0'.substr($digits, 2);
            } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
                $digits = '0'.$digits;
            }
            if (preg_match('/^09\d{9}$/', $digits)) {
                return $digits;
            }
        }

        return null;
    }

    private function titleCase(string $value): string
    {
        // Payroll stores names in capitals; "DELA CRUZ" → "Dela Cruz".
        return mb_strtoupper($value) === $value ? mb_convert_case(mb_strtolower($value), MB_CASE_TITLE) : $value;
    }
}
