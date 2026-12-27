<?php

namespace App\Support;

use Closure;

final class SafeWebhookUrl
{
    /**
     * Valida que una URL configurable por un tenant use HTTPS y apunte a un
     * host público (bloquea loopback, redes privadas, metadata y redirects
     * posteriores en los clientes HTTP).
     */
    public static function isValid(mixed $url, bool $requireHttps = true): bool
    {
        if (! is_string($url) || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        if ($requireHttps && $scheme !== 'https') {
            return false;
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal')
            || $host === 'metadata.google.internal') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($host);
        }

        $resolved = @gethostbynamel($host);

        if (is_array($resolved)) {
            foreach ($resolved as $ip) {
                if (! self::isPublicIp($ip)) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function rule(bool $requireHttps = true): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($requireHttps): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! self::isValid($value, $requireHttps)) {
                $fail('La URL debe ser HTTPS y apuntar a un host público válido.');
            }
        };
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
