<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\Cache;

class PlatformSettings
{
    private const CACHE_KEY = 'platform.settings.v1';

    /** @return array<string,mixed> key => stored value (only keys present in the registry) */
    public function stored(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 300, fn () => PlatformSetting::query()->pluck('value', 'key')->map(fn ($v) => is_array($v) ? ($v['v'] ?? null) : $v)->all());
        } catch (\Throwable) {
            return []; // table not migrated yet (fresh install / migrating)
        }
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        $def = config("platform.settings.{$key}");
        $stored = $this->stored();
        if (array_key_exists($key, $stored) && $stored[$key] !== null && $stored[$key] !== '') {
            return $stored[$key];
        }
        $default = $def['default'] ?? $fallback;
        if ($key === 'platform_name') {
            return config('app.name');
        }

        return $default ?? $fallback;
    }

    /** Maximum upload size in kilobytes, as configured by the platform (validation `max:` units). */
    public function uploadLimitKb(): int
    {
        return max(1, (int) $this->get('upload_limit_mb', 5)) * 1024;
    }

    public function set(string $key, mixed $value, ?User $actor = null): void
    {
        abort_unless(config("platform.settings.{$key}"), 422, 'Unknown setting.');
        $type = config("platform.settings.{$key}.type");
        $value = match ($type) {
            'int' => $value === null || $value === '' ? null : (int) $value,
            default => $value === null || $value === '' ? null : (string) $value,
        };
        PlatformSetting::updateOrCreate(['key' => $key], ['value' => ['v' => $value], 'updated_by' => $actor?->id]);
        Cache::forget(self::CACHE_KEY);
    }

    /** Apply a validated batch of settings and audit what changed. Returns the changes. */
    public function apply(array $values, User $actor): array
    {
        $changes = [];
        foreach ($values as $key => $value) {
            $before = $this->get($key);
            $this->set($key, $value, $actor);
            $after = $this->get($key);
            if ($before != $after) {
                $changes[$key] = ['from' => $before, 'to' => $after];
            }
        }
        if ($changes) {
            Audit::platform('platform.settings_changed', null, null, 'Platform settings changed: '.implode(', ', array_keys($changes)), $changes);
        }

        return $changes;
    }
}
