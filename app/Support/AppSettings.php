<?php

namespace App\Support;

use App\Models\Setting;
use InvalidArgumentException;

/**
 * Reads and writes the key/value parameters (docs/proyecto.md 4.3). Without a
 * row, the default of config/stpro.php applies. Registered as a scoped
 * binding: the rows are read once per request (or queued job) and the
 * instance is dropped afterwards, so a worker never keeps stale values.
 * Writes go through the Setting model, so they are logged ("settings" log).
 */
class AppSettings
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $values = null;

    public static function instance(): self
    {
        return app(self::class);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $values = $this->values();

        if (array_key_exists($key, $values)) {
            return $values[$key];
        }

        return config('stpro.'.$key, $default);
    }

    public function bool(string $key, bool $default = false): bool
    {
        return (bool) $this->get($key, $default);
    }

    public function set(string $key, mixed $value): Setting
    {
        if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $key) !== 1) {
            throw new InvalidArgumentException("Clave de parámetro inválida: {$key}");
        }

        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $setting->fill(['value' => $value])->save();

        $this->values = null;

        return $setting;
    }

    /**
     * Drops the per-request cache (the next read queries again).
     */
    public function flush(): void
    {
        $this->values = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function values(): array
    {
        return $this->values ??= Setting::query()->pluck('value', 'key')->all();
    }
}
