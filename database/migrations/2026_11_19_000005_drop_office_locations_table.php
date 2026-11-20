<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Office map pins (Admin → Office Locations, ticket "Directions to the office") were removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('office_locations');
    }

    public function down(): void
    {
        Schema::create('office_locations', function (Blueprint $table) {
            $table->id();
            $table->string('office_code', 5)->unique();
            $table->string('building')->nullable();
            $table->string('floor', 50)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamps();
        });
    }
};
