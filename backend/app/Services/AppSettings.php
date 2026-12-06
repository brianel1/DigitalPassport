<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Small key/value store for settings that administrators change at runtime. */
class AppSettings
{
    private const CACHE_KEY = 'app-settings';

    /** @var array{at: float, values: array<string, string|null>}|null Short in-process copy, so one request reads settings once. */
    private ?array $memo = null;

    /** @return array<string, string|null> */
    public function all(): array
    {
        if ($this->memo && microtime(true) - $this->memo['at'] < 5) return $this->memo['values'];
        try {
            $values = Cache::remember(self::CACHE_KEY, 300, fn () => DB::table('app_settings')->pluck('value', 'key')->all());
        } catch (Throwable) {
            $values = [];
        }
        $this->memo = ['at' => microtime(true), 'values' => $values];
        return $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->all()[$key] ?? null;
        return $value === null || $value === '' ? $default : $value;
    }

    /** @param array<string, scalar|null> $values */
    public function put(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('app_settings')->updateOrInsert(['key' => $key], ['value' => $value === null ? null : (string) $value, 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget(self::CACHE_KEY);
        $this->memo = null;
    }
}
