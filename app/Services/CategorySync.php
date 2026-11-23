<?php

namespace App\Services;

use App\Models\AccomplishmentCategory;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the ticket categories from Accomplishment (ITU-SERVER) into the helpdesk.
 *
 * - Accomplishment categories with is_online = 1 become active ticket categories (New Ticket) and
 *   is_online = 2 become active event categories (personnel request "Type of event"); matched by
 *   categories.accomplishment_id, the name follows the Accomplishment description, kind follows is_online.
 * - Linked categories that are no longer online are hidden (is_active = false). They are never
 *   deleted, so old tickets keep their category.
 * - The helpdesk's own ticket categories (no accomplishment_id) are hidden while at least one
 *   Accomplishment ticket category is online, and shown again if none are (so New Ticket is never
 *   empty). Event types ("Type of event") come only from Accomplishment categories with is_online = 2;
 *   the old built-in event categories are kept hidden for old requests.
 */
class CategorySync
{
    private const STAMP = 'categories.accomplishment_synced_at';

    /** Run a sync if the last one is older than $minutes. Never throws (New Ticket must keep working). */
    public function syncIfStale(int $minutes = 10): void
    {
        if (Cache::has(self::STAMP)) {
            return;
        }
        Cache::put(self::STAMP, now()->toIso8601String(), now()->addMinutes($minutes));

        try {
            $this->sync();
        } catch (Throwable $e) {
            Log::warning('Category sync from Accomplishment failed: '.$e->getMessage());
        }
    }

    /**
     * @return array{online: int, created: int, updated: int, hidden: int}
     */
    public function sync(): array
    {
        $online = AccomplishmentCategory::query()->shown()->orderBy('id')->get(['id', 'description', 'is_online']);
        $stats = ['online' => $online->count(), 'created' => 0, 'updated' => 0, 'hidden' => 0];

        DB::transaction(function () use ($online, &$stats) {
            $onlineIds = [];
            $hasKind = [Category::KIND_TICKET => false, Category::KIND_EVENT => false];

            foreach ($online as $remote) {
                $onlineIds[] = $remote->id;
                $kind = (int) $remote->is_online === AccomplishmentCategory::SHOW_EVENT ? Category::KIND_EVENT : Category::KIND_TICKET;
                $hasKind[$kind] = true;
                $name = $this->uniqueName(trim((string) $remote->description) ?: "Category {$remote->id}", $remote->id, $kind);

                $local = Category::where('accomplishment_id', $remote->id)->first()
                    // Reuse a helpdesk-only category with the same name and kind instead of creating a duplicate
                    // (e.g. the hidden built-in "Seminar" event type: old requests then show the linked category).
                    ?? Category::whereNull('accomplishment_id')->where('name', $name)->where('kind', $kind)->first();

                if (! $local) {
                    Category::create(['name' => $name, 'default_priority' => 'normal', 'is_active' => true, 'kind' => $kind])
                        ->forceFill(['accomplishment_id' => $remote->id])->save();
                    $stats['created']++;

                    continue;
                }

                $local->forceFill(['accomplishment_id' => $remote->id, 'name' => $name, 'is_active' => true, 'kind' => $kind]);
                if ($local->isDirty()) {
                    $local->save();
                    $stats['updated']++;
                }
            }

            // Linked categories that are no longer online.
            $stats['hidden'] += Category::whereNotNull('accomplishment_id')
                ->whereNotIn('accomplishment_id', $onlineIds ?: [0])
                ->where('is_active', true)
                ->update(['is_active' => false]);

            // Helpdesk-only ticket categories: hidden while Accomplishment provides the ticket list
            // (is_online = 1), shown again when it provides none, so New Ticket is never empty.
            $ownTickets = Category::whereNull('accomplishment_id')->where('kind', Category::KIND_TICKET);
            if ($hasKind[Category::KIND_TICKET]) {
                $stats['hidden'] += (clone $ownTickets)->where('is_active', true)->update(['is_active' => false]);
            } else {
                (clone $ownTickets)->where('is_active', false)->update(['is_active' => true]);
            }

            // Event types come ONLY from Accomplishment (is_online = 2). The old built-in event
            // categories stay hidden; they are kept only so old requests keep their saved category.
            $stats['hidden'] += Category::whereNull('accomplishment_id')->where('kind', Category::KIND_EVENT)
                ->where('is_active', true)->update(['is_active' => false]);
        });

        return $stats;
    }

    /** Helpdesk names are unique (max 100). Accomplishment has duplicates, e.g. "Office Transaction Track Record". */
    private function uniqueName(string $name, int $remoteId, string $kind): string
    {
        $base = Str::limit($name, 95, '');
        $candidate = $base;
        // Taken by another linked category, or by a helpdesk-only category of the other kind?
        // (A helpdesk-only category of the same kind, e.g. the built-in "Seminar", is reused instead.)
        $taken = fn (string $n) => Category::where('name', $n)->where(fn ($q) => $q
            ->where(fn ($l) => $l->whereNotNull('accomplishment_id')->where('accomplishment_id', '!=', $remoteId))
            ->orWhere(fn ($o) => $o->whereNull('accomplishment_id')->where('kind', '!=', $kind)))->exists();
        for ($n = 2; $taken($candidate); $n++) {
            $candidate = "{$base} ({$n})";
        }

        return $candidate;
    }
}
