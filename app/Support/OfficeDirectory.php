<?php

namespace App\Support;

use App\Models\Office;
use Illuminate\Support\Facades\Cache;

/**
 * Cached list of offices from DTRPayroll (read-only).
 * Keeps the payroll DB from being hit on every page load.
 */
class OfficeDirectory
{
    private const CACHE_KEY = 'dtr_payroll.offices';

    private const TTL_SECONDS = 600;

    /** @return list<array{code: string, name: string, short: string|null}> */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn () => Office::forSelect()
            ->get()
            ->map(fn (Office $o) => ['code' => $o->code, 'name' => $o->name, 'short' => $o->short])
            ->values()
            ->all());
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_column($this->all(), 'code');
    }

    public function name(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        foreach ($this->all() as $office) {
            if ($office['code'] === trim($code)) {
                return $office['name'];
            }
        }

        return null;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
