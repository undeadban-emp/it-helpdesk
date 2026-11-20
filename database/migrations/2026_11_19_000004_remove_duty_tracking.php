<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * On-duty toggle and the Live Map were removed (replaced by the Ticket Board).
 * Drops the duty flag and last known GPS position from users.
 * The old trips / location_pings tables stay as history.
 */
return new class extends Migration
{
    private array $columns = ['on_duty', 'last_latitude', 'last_longitude', 'last_accuracy', 'last_located_at'];

    public function up(): void
    {
        $existing = array_values(array_filter($this->columns, fn ($c) => Schema::hasColumn('users', $c)));
        if ($existing) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('on_duty')->default(false);
            $table->decimal('last_latitude', 10, 7)->nullable();
            $table->decimal('last_longitude', 10, 7)->nullable();
            $table->unsignedInteger('last_accuracy')->nullable();
            $table->timestamp('last_located_at')->nullable();
        });
    }
};
