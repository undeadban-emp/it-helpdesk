<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Type of event" is always saved as a category (personnel_requests.category_id).
 * The built-in event types become helpdesk event categories (categories.code = the old key),
 * and existing requests get their category filled in from event_type.
 * They are created hidden: "Type of event" choices come only from Accomplishment categories with
 * is_online = 2 (CategorySync). They exist so old requests keep a saved category.
 */
return new class extends Migration
{
    /** Old fixed keys → labels (same as PersonnelRequestOptions::EVENT_TYPES at the time). */
    private const EVENT_TYPES = [
        'seminar' => 'Seminar',
        'meeting' => 'Meeting',
        'training' => 'Training / Workshop',
        'conference' => 'Conference / Forum',
        'ceremony' => 'Ceremony / Program',
        'other' => 'Other',
    ];

    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->index(); // built-in key, e.g. "seminar"
        });

        foreach (self::EVENT_TYPES as $code => $name) {
            $existing = DB::table('categories')->where('name', $name)->first();
            if ($existing) {
                // Only claim a same-named row if it isn't already used for tickets.
                if (($existing->kind ?? 'ticket') === 'event' || ! DB::table('tickets')->where('category_id', $existing->id)->exists()) {
                    DB::table('categories')->where('id', $existing->id)->update(['code' => $code, 'kind' => 'event', 'is_active' => false]);
                }

                continue;
            }
            DB::table('categories')->insert([
                'name' => $name, 'code' => $code, 'kind' => 'event', 'default_priority' => 'normal',
                'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Fill in category_id for requests saved with an old key.
        foreach (DB::table('categories')->where('kind', 'event')->whereNotNull('code')->get(['id', 'code']) as $c) {
            DB::table('personnel_requests')->whereNull('category_id')->where('event_type', $c->code)->update(['category_id' => $c->id]);
        }
    }

    public function down(): void
    {
        DB::table('personnel_requests')->whereIn('category_id', DB::table('categories')->whereNotNull('code')->select('id'))->update(['category_id' => null]);
        DB::table('categories')->whereNotNull('code')->whereNull('accomplishment_id')->delete();
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['code']);
            $table->dropColumn('code');
        });
    }
};
