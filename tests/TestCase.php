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
        $this->fakeAccomplishment();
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

    /**
     * Stand-in for Accomplishment.dbo.categories on ITU-SERVER (in-memory sqlite).
     */
    private function fakeAccomplishment(): void
    {
        config(['database.connections.accomplishment' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge('accomplishment');

        Schema::connection('accomplishment')->create('categories', function (Blueprint $table) {
            $table->id(); // identity on ITU-SERVER too
            $table->string('description');
            $table->string('remarks')->default('Discharged');
            $table->timestamps();
            $table->integer('is_online')->nullable();
        });

        Schema::connection('accomplishment')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firstname');
            $table->string('middlename')->default('');
            $table->string('lastname');
            $table->string('username');
            $table->string('position')->default('');
            $table->string('email')->default('');
            $table->string('password')->default('x');
            $table->timestamps();
        });

        Schema::connection('accomplishment')->create('accomplishments', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('control_no');
            $table->string('office');
            $table->dateTime('request_date');
            $table->dateTime('date_acted');
            $table->dateTime('date_completed');
            $table->string('problem', 255);
            $table->string('solution', 255);
            $table->string('requested_by');
            $table->string('approved_by');
            $table->timestamps();
            $table->integer('category')->nullable();
        });
    }

    /**
     * A "Type of event" choice: an Accomplishment category with is_online = 2, synced into the helpdesk.
     * Returns the helpdesk category id as sent by the form.
     */
    protected function eventType(string $name = 'Seminar Support', int $accomplishmentId = 40080): string
    {
        $this->accomplishmentCategory($accomplishmentId, $name, 2);
        app(\App\Services\CategorySync::class)->sync();

        return (string) \App\Models\Category::where('accomplishment_id', $accomplishmentId)->value('id');
    }

    /** Add an Accomplishment user (IT staff account in the Accomplishment system). */
    protected function accomplishmentUser(string $first, string $last, string $username): int
    {
        return (int) DB::connection('accomplishment')->table('users')->insertGetId([
            'firstname' => $first, 'lastname' => $last, 'username' => $username, 'position' => 'Computer Programmer',
        ]);
    }

    /** Add an Accomplishment category for category-sync tests. */
    protected function accomplishmentCategory(int $id, string $description, ?int $isOnline = 1): void
    {
        DB::connection('accomplishment')->table('categories')->insert(['id' => $id, 'description' => $description, 'is_online' => $isOnline]);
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
