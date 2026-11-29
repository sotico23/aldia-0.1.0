<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ShopAuthSettings
{
    public const PROVIDERS = ['google', 'facebook'];

    public const CALLBACK = 'cl.redcliente.shop://auth';

    private const GROUP = 'shop_auth';

    private const CACHE = 'shop-auth-settings:v1';

    private const SECRETS = ['google_client_secret', 'facebook_client_secret'];

    public static function defaults(): array
    {
        return [
            'google_enabled' => true,
            'facebook_enabled' => true,
            'registration_open' => true,
            'mobile_callback_uri' => self::CALLBACK,
            'mobile_redirect_allowlist' => [self::CALLBACK],
            'mobile_auth_mode' => 'web_oauth',
            'google_sha1_debug' => '',
            'google_sha1_release' => '',
            'facebook_key_hash_debug' => '',
            'facebook_key_hash_release' => '',
            'mobile_token_minutes' => config('sanctum.expiration') ?? 43200,
            'min_app_version' => '0.0.0',
            'latest_app_version' => '0.0.0',
            'apk_update_url' => '',
            'maintenance_enabled' => false,
            'maintenance_message' => '',
            'request_timeout_seconds' => 25,
            'request_retries' => 0,
            'mobile_social_enabled' => true,
            'scanner_enabled' => false,
            'push_enabled' => false,
        ];
    }

    public static function values(): array
    {
        try {
            $rows = Cache::remember(self::CACHE, 300, fn () => Setting::group(self::GROUP)
                ->get(['key', 'value', 'is_encrypted'])->mapWithKeys(fn (Setting $entry) => [
                    substr($entry->key, strlen('shop_auth.')) => [$entry->getRawOriginal('value'), $entry->is_encrypted],
                ])->all());
        } catch (Throwable) {
            return self::defaults();
        }

        $values = self::defaults();
        foreach ($rows as $key => [$raw, $encrypted]) {
            if ($raw === null) {
                continue;
            }

            try {
                $value = json_decode($encrypted ? Crypt::decryptString($raw) : $raw, true, flags: JSON_THROW_ON_ERROR);
                if ($value !== null) {
                    $values[$key] = $value;
                }
            } catch (Throwable) {
                // A rotated key or legacy row should leave the configured fallback usable.
            }
        }

        return $values;
    }

    public static function applyOAuth(): void
    {
        $values = self::values();
        foreach (self::PROVIDERS as $provider) {
            foreach (['client_id' => 'client_id', 'client_secret' => 'client_secret', 'redirect_uri' => 'redirect'] as $field => $config) {
                if (filled($values[$provider.'_'.$field] ?? null)) {
                    config(['services.'.$provider.'.'.$config => $values[$provider.'_'.$field]]);
                }
            }
        }
    }

    public static function save(array $data, int $actor): void
    {
        $changed = DB::transaction(function () use ($data) {
            $changed = [];
            foreach ($data as $key => $value) {
                if (in_array($key, self::SECRETS, true) && blank($value)) {
                    continue;
                }

                $entry = Setting::firstOrNew(['key' => 'shop_auth.'.$key]);
                $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                if ($entry->exists && $entry->value === $encoded) {
                    continue;
                }
                $entry->fill([
                    'group' => self::GROUP,
                    'is_encrypted' => in_array($key, self::SECRETS, true),
                    'value' => $encoded,
                ])->save();
                $changed[] = $key;
            }

            return $changed;
        }, 3);

        Cache::forget(self::CACHE);
        if ($changed !== []) {
            Log::notice('Configuración de autenticación y APK modificada', [
                'actor_id' => $actor,
                'changed_keys' => $changed,
            ]);
        }
    }

    public static function enabled(string $provider, ?array $values = null): bool
    {
        return (bool) (($values ?? self::values())[$provider.'_enabled'] ?? true);
    }

    public static function configured(string $provider): bool
    {
        return filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"))
            && filled(config("services.{$provider}.redirect"));
    }

    public static function callback(?array $values = null): ?string
    {
        $values ??= self::values();

        return $values['mobile_callback_uri'] === self::CALLBACK
            && in_array(self::CALLBACK, $values['mobile_redirect_allowlist'], true)
            ? self::CALLBACK : null;
    }

    public static function mobileAvailable(?array $values = null): bool
    {
        $values ??= self::values();

        return $values['mobile_social_enabled'] && ! $values['maintenance_enabled']
            && $values['mobile_auth_mode'] === 'web_oauth' && self::callback($values) !== null;
    }

    public static function publicConfig(): array
    {
        $values = self::values();
        $public = array_intersect_key($values, array_flip([
            'registration_open', 'mobile_auth_mode', 'min_app_version',
            'latest_app_version', 'apk_update_url', 'maintenance_enabled', 'maintenance_message',
            'request_timeout_seconds', 'request_retries', 'mobile_social_enabled',
            'scanner_enabled', 'push_enabled',
        ]));

        $public['api_base_url'] = url('/api');
        $public['mobile_callback_uri'] = self::callback($values);
        $public['mobile_redirect_allowlist'] = array_values(array_intersect([self::CALLBACK], $values['mobile_redirect_allowlist']));
        $available = self::mobileAvailable($values);
        $public['providers'] = [
            'google' => $available && self::enabled('google', $values) && self::configured('google'),
            'facebook' => $available && self::enabled('facebook', $values) && self::configured('facebook'),
            'telegram' => $available && filled(config('services.telegram.bot')) && filled(config('services.telegram.client_secret')),
        ];

        return $public;
    }
}
