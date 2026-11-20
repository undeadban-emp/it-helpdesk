<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Technician duty status + location tracking.
 *  - On duty: last known position is kept on the user row (overwritten, no history).
 *  - During a trip: every ping is stored in location_pings (purged after 30 days).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_available');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('on_duty')->default(false);
            $table->decimal('last_latitude', 10, 7)->nullable();
            $table->decimal('last_longitude', 10, 7)->nullable();
            $table->unsignedInteger('last_accuracy')->nullable(); // metres
            $table->timestamp('last_located_at')->nullable();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('users');
            $table->timestamp('started_at');
            $table->timestamp('arrived_at')->nullable();
            $table->string('arrival_method', 10)->nullable(); // auto | manual
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['technician_id', 'ended_at']);
        });

        Schema::create('location_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('accuracy')->nullable();
            $table->timestamp('recorded_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_pings');
        Schema::dropIfExists('trips');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['on_duty', 'last_latitude', 'last_longitude', 'last_accuracy', 'last_located_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_available')->default(true);
        });
    }
};
