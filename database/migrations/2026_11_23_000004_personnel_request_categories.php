<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personnel request event types come from Accomplishment categories (is_online = 2), like ticket
 * categories (is_online = 1). Completed requests are recorded in Accomplishment per assigned person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('kind', 10)->default('ticket')->index(); // ticket | event
        });

        Schema::table('personnel_requests', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('event_type', 20)->nullable()->change(); // old fixed keys stay readable
        });

        Schema::table('personnel_request_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('accomplishment_id')->nullable();
            $table->string('accomplishment_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personnel_request_assignments', fn (Blueprint $table) => $table->dropColumn(['accomplishment_id', 'accomplishment_error']));
        Schema::table('personnel_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
