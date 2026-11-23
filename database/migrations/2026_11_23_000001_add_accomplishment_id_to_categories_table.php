<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Links a helpdesk category to Accomplishment.dbo.categories.id (ITU-SERVER).
 * Categories with is_online = 1 there are copied here by App\Services\CategorySync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedBigInteger('accomplishment_id')->nullable();
        });

        if (DB::getDriverName() === 'sqlsrv') {
            // SQL Server treats NULLs as equal in a plain unique index; filter them out.
            DB::statement('CREATE UNIQUE INDEX categories_accomplishment_id_unique ON categories (accomplishment_id) WHERE accomplishment_id IS NOT NULL');
        } else {
            Schema::table('categories', fn (Blueprint $table) => $table->unique('accomplishment_id'));
        }
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique('categories_accomplishment_id_unique');
            $table->dropColumn('accomplishment_id');
        });
    }
};
