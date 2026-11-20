<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Links an account to DTRPayroll.dbo.Employees.Employee_id (set by Employee ID sign-up).
 * One account per employee. Admin-created accounts may leave it empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_id', 8)->nullable();
        });

        if (DB::getDriverName() === 'sqlsrv') {
            // SQL Server treats NULLs as equal in a plain unique index; filter them out.
            DB::statement('CREATE UNIQUE INDEX users_employee_id_unique ON users (employee_id) WHERE employee_id IS NOT NULL');
        } else {
            Schema::table('users', fn (Blueprint $table) => $table->unique('employee_id'));
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_employee_id_unique');
            $table->dropColumn('employee_id');
        });
    }
};
