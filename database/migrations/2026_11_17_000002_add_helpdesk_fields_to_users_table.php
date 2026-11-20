<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('requester')->index();
            // DTRPayroll.dbo.Office.OfficeCode — the only data taken from payroll.
            $table->string('office_code', 5)->nullable()->index();
            $table->string('phone', 20)->nullable();
            $table->boolean('is_available')->default(true);
            $table->unsignedTinyInteger('max_active_tickets')->default(3);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropIndex(['office_code']);
            $table->dropColumn(['role', 'office_code', 'phone', 'is_available', 'max_active_tickets']);
        });
    }
};
