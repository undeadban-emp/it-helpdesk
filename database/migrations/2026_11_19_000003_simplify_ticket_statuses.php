<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Simplified workflow: Submitted → Acknowledged → Resolved (+ On Hold, Cancelled).
 *  - assigned / en_route / on_site / in_progress  → acknowledged (or submitted if nobody is assigned)
 *  - closed                                        → resolved
 * Also adds the resolution report (issue found + solution) required when resolving,
 * and ends any open GPS trips (trip tracking was removed).
 */
return new class extends Migration
{
    private const WORKING = ['assigned', 'en_route', 'on_site', 'in_progress'];

    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->text('findings')->nullable()->after('description');  // what the problem turned out to be
            $table->text('solution')->nullable()->after('findings');     // what was done to fix it
        });

        // Tickets nobody is handling go back to the pool as Submitted.
        DB::table('tickets')->whereNull('assigned_tech_id')
            ->whereIn('status', [...self::WORKING, 'acknowledged'])
            ->update(['status' => 'submitted']);
        DB::table('tickets')->whereIn('status', self::WORKING)->update(['status' => 'acknowledged']);
        DB::table('tickets')->where('status', 'closed')->whereNull('resolved_at')->update(['resolved_at' => DB::raw('closed_at')]);
        DB::table('tickets')->where('status', 'closed')->update(['status' => 'resolved']);

        // Keep the timeline readable with the new names.
        foreach (['from_status', 'to_status'] as $col) {
            DB::table('ticket_updates')->whereIn($col, self::WORKING)->update([$col => 'acknowledged']);
            DB::table('ticket_updates')->where($col, 'closed')->update([$col => 'resolved']);
        }

        if (Schema::hasTable('trips')) {
            DB::table('trips')->whereNull('ended_at')->update(['ended_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['findings', 'solution']);
        });
        // Old statuses can't be restored exactly; acknowledged/resolved remain valid values.
    }
};
