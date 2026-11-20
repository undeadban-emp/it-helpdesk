<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Log in with a username. Email becomes optional (only used for
 * notifications and password reset).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable()->after('name');
            $table->string('email')->nullable()->change();
        });

        // Existing accounts (if any): derive a username from the email.
        DB::table('users')->whereNull('username')->orderBy('id')->each(function ($u) {
            $base = strtolower(preg_replace('/[^A-Za-z0-9_.-]/', '', strstr((string) $u->email, '@', true) ?: 'user'));
            DB::table('users')->where('id', $u->id)->update(['username' => substr($base, 0, 24).$u->id]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable(false)->change();
            $table->unique('username');
        });

        // Unique email only when present. SQL Server treats NULLs as duplicates
        // in a plain unique index, so it needs a filtered index.
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (email) WHERE email IS NOT NULL');
        } else {
            Schema::table('users', fn (Blueprint $table) => $table->unique('email'));
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('username');
            $table->string('email')->nullable(false)->change();
            $table->unique('email');
        });
    }
};
