<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Links to the Accomplishment database on ITU-SERVER:
 * - users.accomplishment_user_id → Accomplishment.dbo.users.id (one helpdesk account per Accomplishment user)
 * - tickets.accomplishment_id → Accomplishment.dbo.accomplishments.id (written when the ticket is resolved)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('accomplishment_user_id')->nullable();
        });

        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX users_accomplishment_user_id_unique ON users (accomplishment_user_id) WHERE accomplishment_user_id IS NOT NULL');
        } else {
            Schema::table('users', fn (Blueprint $table) => $table->unique('accomplishment_user_id'));
        }

        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('accomplishment_id')->nullable();
            $table->string('accomplishment_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn(['accomplishment_id', 'accomplishment_error']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_accomplishment_user_id_unique');
            $table->dropColumn('accomplishment_user_id');
        });
    }
};
