<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /** Offices available in every test (stand-in for DTRPayroll.dbo.Office). */
    protected const OFFICES = [
        ['OfficeCode' => '10044', 'Description' => 'ITU - INFORMATION TECHNOLOGY UNIT', 'OfficeShort' => 'ITU'],
        ['OfficeCode' => '10062', 'Description' => 'COMMISSION ON AUDIT', 'OfficeShort' => 'COA'],
        ['OfficeCode' => '20019', 'Description' => 'DILG', 'OfficeShort' => 'DILG'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDtrPayroll();
    }

    /**
     * Point the dtr_payroll connection at an in-memory SQLite database so tests
     * never touch the real payroll server.
     */
    private function fakeDtrPayroll(): void
    {
        config(['database.connections.dtr_payroll' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge('dtr_payroll');

        Schema::connection('dtr_payroll')->create('Office', function (Blueprint $table) {
            $table->string('OfficeCode', 5)->primary();
            $table->string('Description');
            $table->string('OfficeShort', 25)->nullable();
        });
        DB::connection('dtr_payroll')->table('Office')->insert(self::OFFICES);

        // Only the columns the helpdesk reads (the real table has ~90).
        Schema::connection('dtr_payroll')->create('Employees', function (Blueprint $table) {
            $table->string('Employee_id', 8)->primary();
            $table->string('LastName', 60);
            $table->string('FirstName', 60);
            $table->string('MiddleName', 60)->default('');
            $table->string('Suffix', 5)->nullable();
            $table->string('OfficeCode', 5)->nullable();
            $table->string('OfficeCode2', 5)->nullable();
            $table->string('Designation', 150)->nullable();
            $table->string('ContactNumber', 255)->nullable();
            $table->string('Email', 255)->nullable();
            $table->boolean('isActive')->nullable();
        });
    }

    /** Add a payroll employee for sign-up tests. */
    protected function payrollEmployee(array $overrides = []): array
    {
        $row = array_merge([
            'Employee_id' => '1234',
            'LastName' => 'DELA CRUZ',
            'FirstName' => 'JUAN',
            'MiddleName' => 'PEREZ',
            'Suffix' => null,
            'OfficeCode' => '10044',
            'OfficeCode2' => '10062',
            'Designation' => 'Administrative Aide',
            'ContactNumber' => '0917 123 4567',
            'Email' => 'juan@example.com',
            'isActive' => true,
        ], $overrides);
        DB::connection('dtr_payroll')->table('Employees')->insert($row);

        return $row;
    }
}
