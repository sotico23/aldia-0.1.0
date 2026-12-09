<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WeakMap;

class SystemSettings
{
    public const DB_OVERRIDE_KEY = 'SYSTEM_SETTINGS_DB_OVERRIDE';

    private const SNAPSHOT_VERSION = 1;

    private const REDIS_CONFIG_PATHS = ['database.redis.default', 'database.redis.cache', 'reverb.servers.reverb.scaling.server'];

    private const SERVER_GROUPS = ['queue', 'redis', 'reverb'];

    private static ?WeakMap $originalServerConfig = null;

    /**
     * Flattened field catalog keyed by environment variable name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fields(): array
    {
        $fields = [];

        foreach (self::groups() as $groupId => $group) {
            foreach (($group['fields'] ?? []) as $key => $field) {
                $fields[$key] = [...$field, 'group' => $groupId];
            }
        }

        return $fields;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return config('system_settings.groups', []);
    }

    /**
     * Return every persisted setting, preferring the encrypted snapshot so
     * database credentials are available before the database is resolved.
     *
     * @return array<string, string|null>
     */
    public static function values(): array
    {
        $snapshot = self::readSnapshot();

        return $snapshot ?? self::loadFromDatabase();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $values = self::values();

        return array_key_exists($key, $values) ? $values[$key] : $default;
    }

    public static function effectiveValue(string $key, mixed $default = null): mixed
    {
        $value = self::get($key);

        if (filled($value)) {
            return $value;
        }

        return self::fallbackValue($key) ?? $default;
    }

    public static function fallbackValue(string $key): mixed
    {
        $field = self::fields()[$key] ?? [];
        $repository = app('config');
        $original = self::$originalServerConfig[$repository] ?? [];

        foreach ((array) ($field['config'] ?? []) as $target) {
            foreach (self::REDIS_CONFIG_PATHS as $path) {
                if (str_starts_with($target, $path.'.')) {
                    return self::redisConnectionConfig($original[$path] ?? config($path, []))[substr($target, strlen($path) + 1)] ?? null;
                }
            }

            $configured = array_key_exists($target, $original) ? $original[$target] : config($target);

            if (filled($configured)) {
                return $configured;
            }
        }

        return $field['default'] ?? null;
    }

    /** @param array<string, mixed> $connection */
    public static function redisConnectionConfig(array $connection): array
    {
        $parsed = (new ConfigurationUrlParser)->parseConfiguration($connection);
        if (in_array($parsed['driver'] ?? null, ['tcp', 'tls'], true)) {
            $parsed['scheme'] = $parsed['driver'];
        }
        unset($parsed['driver']);

        return $parsed;
    }

    /**
     * Resolve settings that need to reflect database edits during a request.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function currentValues(array $keys): array
    {
        try {
            $stored = Setting::query()
                ->whereIn('key', $keys)
                ->get(['key', 'value', 'is_encrypted'])
                ->pluck('value', 'key');
        } catch (Throwable) {
            $stored = collect();
        }

        $values = [];

        foreach ($keys as $key) {
            $values[$key] = filled($stored->get($key))
                ? $stored->get($key)
                : self::effectiveValue($key);
        }

        return $values;
    }

    public static function has(string $key): bool
    {
        return filled(self::get($key));
    }

    /**
     * Persist a batch of settings.
     *
     * @param  array<string, array{value?: string|null, secret?: bool, group?: string}>  $entries
     */
    public static function save(array $entries): void
    {
        DB::transaction(function () use ($entries): void {
            foreach ($entries as $key => $entry) {
                $setting = Setting::query()->firstOrNew(['key' => $key]);

                $setting->group = $entry['group'] ?? $setting->group ?? 'general';
                $setting->is_encrypted = (bool) ($entry['secret'] ?? false);

                if (array_key_exists('value', $entry)) {
                    $setting->value = $entry['value'];
                }

                $setting->save();
            }
        });

        self::refreshSnapshot();
    }

    public static function forget(string $key): void
    {
        Setting::query()->where('key', $key)->delete();

        self::refreshSnapshot();
    }

    /**
     * Read settings directly from the database, decrypting sensitive rows.
     *
     * @return array<string, string|null>
     */
    public static function loadFromDatabase(): array
    {
        try {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return Setting::query()
                ->get()
                ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Rebuild the encrypted snapshot from the current database state.
     */
    public static function refreshSnapshot(): void
    {
        if (self::snapshotsDisabled()) {
            return;
        }

        try {
            self::writeSnapshot(self::loadFromDatabase());
        } catch (Throwable $exception) {
            self::forgetSnapshot();
            Log::warning('No se pudo escribir el snapshot de configuración del sistema.', [
                'exception_type' => $exception::class,
            ]);
        }
    }

    /**
     * Apply the stored values to Laravel's runtime configuration.
     */
    public static function applyToConfig(): void
    {
        $values = self::values();

        $fields = self::fields();
        self::restoreServerDefaults($fields);

        foreach (array_keys(self::groups()['redis']['fields'] ?? []) as $key) {
            if ($key !== 'REDIS_CLIENT' && filled($values[$key] ?? null)) {
                foreach (self::REDIS_CONFIG_PATHS as $path) {
                    config([$path => self::redisConnectionConfig(config($path, []))]);
                }
                break;
            }
        }

        foreach ($fields as $key => $field) {
            if (! array_key_exists($key, $values) || blank($values[$key])) {
                continue;
            }

            foreach ((array) ($field['config'] ?? []) as $target) {
                $value = $values[$key];

                if (($field['cast'] ?? null) === 'boolean') {
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                } elseif (($field['cast'] ?? null) === 'csv') {
                    $value = array_values(array_filter(
                        array_map('trim', explode(',', (string) $value)),
                        fn (string $item): bool => $item !== '',
                    ));
                } elseif (($field['type'] ?? null) === 'number') {
                    $value = (int) $value;
                }

                config([$target => $value]);
            }
        }

        foreach ([
            'key' => 'REVERB_APP_KEY',
            'host' => 'REVERB_PUBLIC_HOST',
            'port' => 'REVERB_PUBLIC_PORT',
            'scheme' => 'REVERB_PUBLIC_SCHEME',
        ] as $target => $source) {
            if (filled($values[$source] ?? null) && blank($values['VITE_REVERB_'.strtoupper($target)] ?? null)) {
                config(["services.frontend.reverb.{$target}" => config($fields[$source]['config'][0])]);
            }
        }

        if (filled($values['REVERB_SCHEME'] ?? null)) {
            config([
                'broadcasting.connections.reverb.options.useTLS' => $values['REVERB_SCHEME'] === 'https',
                'reverb.apps.apps.0.options.useTLS' => $values['REVERB_SCHEME'] === 'https',
            ]);
        }

        if (($values[self::DB_OVERRIDE_KEY] ?? '0') === '1') {
            self::applyDatabaseConfig($values);
        }
    }

    /** @param array<string, array<string, mixed>> $fields */
    private static function restoreServerDefaults(array $fields): void
    {
        $repository = app('config');
        self::$originalServerConfig ??= new WeakMap;

        if (! isset(self::$originalServerConfig[$repository])) {
            $paths = [...self::REDIS_CONFIG_PATHS, 'broadcasting.connections.reverb.options.useTLS', 'reverb.apps.apps.0.options.useTLS'];
            foreach ($fields as $field) {
                if (in_array($field['group'], self::SERVER_GROUPS, true)) {
                    array_push($paths, ...($field['config'] ?? []));
                }
            }

            self::$originalServerConfig[$repository] = array_combine($paths, array_map(config(...), $paths));
        }

        config(self::$originalServerConfig[$repository]);
    }

    public static function envHasValue(string $key): bool
    {
        return filled(self::fallbackValue($key));
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private static function applyDatabaseConfig(array $values): void
    {
        $connection = $values['DB_CONNECTION'] ?? null;

        if (! is_string($connection) || $connection === '') {
            return;
        }

        if ($connection === 'sqlite') {
            config(['database.default' => 'sqlite']);

            if (filled($values['DB_DATABASE'] ?? null)) {
                config(['database.connections.sqlite.database' => $values['DB_DATABASE']]);
            }

            return;
        }

        // Never break the boot process with a partial configuration.
        foreach (['DB_HOST', 'DB_DATABASE'] as $required) {
            if (blank($values[$required] ?? null)) {
                return;
            }
        }

        config(['database.default' => $connection]);

        $targets = in_array($connection, ['mysql', 'mariadb'], true)
            ? ['mysql', 'mariadb']
            : [$connection];

        $map = [
            'DB_HOST' => 'host',
            'DB_PORT' => 'port',
            'DB_DATABASE' => 'database',
            'DB_USERNAME' => 'username',
            'DB_PASSWORD' => 'password',
        ];

        foreach ($targets as $target) {
            foreach ($map as $key => $attribute) {
                if (array_key_exists($key, $values) && $values[$key] !== null) {
                    config(["database.connections.{$target}.{$attribute}" => $values[$key]]);
                }
            }
        }
    }

    /**
     * @return array<string, string|null>|null
     */
    public static function readSnapshot(): ?array
    {
        if (self::snapshotsDisabled()) {
            return null;
        }

        $path = self::snapshotPath();

        if (! is_file($path)) {
            return null;
        }

        try {
            $payload = json_decode(
                Crypt::decryptString((string) file_get_contents($path)),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            if (($payload['version'] ?? null) !== self::SNAPSHOT_VERSION) {
                return null;
            }

            return is_array($payload['values'] ?? null) ? $payload['values'] : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function forgetSnapshot(): void
    {
        $path = self::snapshotPath();

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private static function writeSnapshot(array $values): void
    {
        $path = self::snapshotPath();

        File::ensureDirectoryExists(dirname($path));

        $payload = Crypt::encryptString(json_encode([
            'version' => self::SNAPSHOT_VERSION,
            'generated_at' => now()->toIso8601String(),
            'values' => $values,
        ], JSON_THROW_ON_ERROR));

        File::replace($path, $payload);
    }

    private static function snapshotPath(): string
    {
        $configured = config('system_settings.snapshot_path');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return storage_path('framework/system-settings-'.app()->environment().'.json');
    }

    /**
     * Runtime injection and snapshots must never run while testing, otherwise
     * a snapshot written by a test could hijack the database connection.
     */
    public static function isRuntimeEnabled(): bool
    {
        return ! app()->runningUnitTests()
            && ! self::runningTestCommand()
            && ! self::buildingConfigCache()
            && (bool) config('system_settings.snapshot_enabled', true);
    }

    private static function buildingConfigCache(): bool
    {
        return app()->runningInConsole()
            && (in_array('config:cache', $_SERVER['argv'] ?? [], true) || in_array('optimize', $_SERVER['argv'] ?? [], true));
    }

    private static function runningTestCommand(): bool
    {
        if (! app()->runningInConsole()) {
            return false;
        }

        $command = implode(' ', array_slice($_SERVER['argv'] ?? [], 0, 3));

        return str_contains($command, 'pest')
            || str_contains($command, 'phpunit')
            || preg_match('/\btest\b/', $command) === 1;
    }

    private static function snapshotsDisabled(): bool
    {
        return ! self::isRuntimeEnabled();
    }
}
