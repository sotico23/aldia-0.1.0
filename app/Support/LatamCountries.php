<?php

namespace App\Support;

use Illuminate\Support\Str;

class LatamCountries
{
    public const DEFAULT_COUNTRY = 'CL';

    /**
     * Catálogo de países de Latinoamérica usado para nacionalidad y teléfono.
     *
     * @var array<string, array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string}>
     */
    private const COUNTRIES = [
        'AR' => [
            'code' => 'AR',
            'name' => 'Argentina',
            'nationality' => 'Argentina',
            'phone_code' => '+54',
            'min_digits' => 10,
            'max_digits' => 11,
            'placeholder' => '9 11 1234 5678',
        ],
        'BO' => [
            'code' => 'BO',
            'name' => 'Bolivia',
            'nationality' => 'Boliviana',
            'phone_code' => '+591',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '7 123 4567',
        ],
        'BR' => [
            'code' => 'BR',
            'name' => 'Brasil',
            'nationality' => 'Brasileña',
            'phone_code' => '+55',
            'min_digits' => 10,
            'max_digits' => 11,
            'placeholder' => '11 91234 5678',
        ],
        'CL' => [
            'code' => 'CL',
            'name' => 'Chile',
            'nationality' => 'Chilena',
            'phone_code' => '+56',
            'min_digits' => 8,
            'max_digits' => 9,
            'placeholder' => '9 1234 5678',
        ],
        'CO' => [
            'code' => 'CO',
            'name' => 'Colombia',
            'nationality' => 'Colombiana',
            'phone_code' => '+57',
            'min_digits' => 10,
            'max_digits' => 10,
            'placeholder' => '300 123 4567',
        ],
        'CR' => [
            'code' => 'CR',
            'name' => 'Costa Rica',
            'nationality' => 'Costarricense',
            'phone_code' => '+506',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '8123 4567',
        ],
        'CU' => [
            'code' => 'CU',
            'name' => 'Cuba',
            'nationality' => 'Cubana',
            'phone_code' => '+53',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '5 123 4567',
        ],
        'EC' => [
            'code' => 'EC',
            'name' => 'Ecuador',
            'nationality' => 'Ecuatoriana',
            'phone_code' => '+593',
            'min_digits' => 8,
            'max_digits' => 9,
            'placeholder' => '9 1234 5678',
        ],
        'SV' => [
            'code' => 'SV',
            'name' => 'El Salvador',
            'nationality' => 'Salvadoreña',
            'phone_code' => '+503',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '7123 4567',
        ],
        'GT' => [
            'code' => 'GT',
            'name' => 'Guatemala',
            'nationality' => 'Guatemalteca',
            'phone_code' => '+502',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '5123 4567',
        ],
        'HN' => [
            'code' => 'HN',
            'name' => 'Honduras',
            'nationality' => 'Hondureña',
            'phone_code' => '+504',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '9123 4567',
        ],
        'MX' => [
            'code' => 'MX',
            'name' => 'México',
            'nationality' => 'Mexicana',
            'phone_code' => '+52',
            'min_digits' => 10,
            'max_digits' => 10,
            'placeholder' => '55 1234 5678',
        ],
        'NI' => [
            'code' => 'NI',
            'name' => 'Nicaragua',
            'nationality' => 'Nicaragüense',
            'phone_code' => '+505',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '8123 4567',
        ],
        'PA' => [
            'code' => 'PA',
            'name' => 'Panamá',
            'nationality' => 'Panameña',
            'phone_code' => '+507',
            'min_digits' => 7,
            'max_digits' => 8,
            'placeholder' => '6123 4567',
        ],
        'PY' => [
            'code' => 'PY',
            'name' => 'Paraguay',
            'nationality' => 'Paraguaya',
            'phone_code' => '+595',
            'min_digits' => 8,
            'max_digits' => 9,
            'placeholder' => '981 123 456',
        ],
        'PE' => [
            'code' => 'PE',
            'name' => 'Perú',
            'nationality' => 'Peruana',
            'phone_code' => '+51',
            'min_digits' => 8,
            'max_digits' => 9,
            'placeholder' => '912 345 678',
        ],
        'DO' => [
            'code' => 'DO',
            'name' => 'República Dominicana',
            'nationality' => 'Dominicana',
            'phone_code' => '+1',
            'min_digits' => 10,
            'max_digits' => 10,
            'placeholder' => '809 123 4567',
        ],
        'UY' => [
            'code' => 'UY',
            'name' => 'Uruguay',
            'nationality' => 'Uruguaya',
            'phone_code' => '+598',
            'min_digits' => 8,
            'max_digits' => 8,
            'placeholder' => '91 234 567',
        ],
        'VE' => [
            'code' => 'VE',
            'name' => 'Venezuela',
            'nationality' => 'Venezolana',
            'phone_code' => '+58',
            'min_digits' => 10,
            'max_digits' => 10,
            'placeholder' => '412 123 4567',
        ],
    ];

    /**
     * @return list<array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string}>
     */
    public static function all(): array
    {
        return array_values(self::COUNTRIES);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::COUNTRIES);
    }

    /**
     * @return array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string}|null
     */
    public static function find(?string $code): ?array
    {
        $normalized = strtoupper(trim((string) $code));

        if ($normalized === '') {
            return null;
        }

        return self::COUNTRIES[$normalized] ?? null;
    }

    public static function resolveCode(?string $code): string
    {
        return self::find($code)['code'] ?? self::DEFAULT_COUNTRY;
    }

    public static function nationality(?string $code): ?string
    {
        return self::find($code)['nationality'] ?? null;
    }

    /**
     * @return array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string}|null
     */
    public static function findByText(?string $text): ?array
    {
        $normalized = self::fold((string) $text);

        if ($normalized === '') {
            return null;
        }

        foreach (self::COUNTRIES as $country) {
            $candidates = [
                self::fold($country['code']),
                self::fold($country['name']),
                self::fold($country['nationality']),
                preg_replace('/a$/', 'o', self::fold($country['name'])),
                preg_replace('/o$/', 'a', self::fold($country['name'])),
                preg_replace('/a$/', 'o', self::fold($country['nationality'])),
                preg_replace('/o$/', 'a', self::fold($country['nationality'])),
            ];

            if (in_array($normalized, $candidates, true)) {
                return $country;
            }
        }

        return null;
    }

    /**
     * Separa un teléfono almacenado en país y número local.
     *
     * @return array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string, local: string}|null
     */
    public static function parsePhone(?string $phone, ?string $defaultCountry = null): ?array
    {
        $raw = trim((string) $phone);

        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return null;
        }

        $sorted = self::all();
        usort($sorted, fn (array $a, array $b): int => strlen($b['phone_code']) <=> strlen($a['phone_code']));

        if (str_starts_with($raw, '+')) {
            return self::matchByPrefix($digits, $sorted);
        }

        $default = self::find($defaultCountry);

        if ($default !== null) {
            $length = strlen($digits);

            if ($length >= $default['min_digits'] && $length <= $default['max_digits']) {
                return $default + ['local' => $digits];
            }
        }

        $matched = self::matchByPrefix($digits, $sorted);

        if ($matched !== null) {
            return $matched;
        }

        if ($default !== null) {
            return $default + ['local' => $digits];
        }

        return null;
    }

    /**
     * @param  list<array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string}>  $countries
     * @return array{code: string, name: string, nationality: string, phone_code: string, min_digits: int, max_digits: int, placeholder: string, local: string}|null
     */
    private static function matchByPrefix(string $digits, array $countries): ?array
    {
        $fallback = null;

        foreach ($countries as $country) {
            $prefix = ltrim($country['phone_code'], '+');

            if ($prefix === '' || ! str_starts_with($digits, $prefix)) {
                continue;
            }

            $local = substr($digits, strlen($prefix));
            $length = strlen($local);

            if ($length <= 0) {
                continue;
            }

            if ($length >= $country['min_digits'] && $length <= $country['max_digits']) {
                return $country + ['local' => $local];
            }

            if ($fallback === null && $length >= 4 && $length <= 15) {
                $fallback = $country + ['local' => $local];
            }
        }

        return $fallback;
    }

    public static function toE164(array|string|null $country, ?string $local): ?string
    {
        $pais = is_array($country) ? $country : self::find($country);

        if ($pais === null) {
            return null;
        }

        $prefix = ltrim($pais['phone_code'], '+');
        $digits = preg_replace('/\D+/', '', (string) $local) ?? '';

        if ($prefix === '' || $digits === '') {
            return null;
        }

        return '+'.$prefix.$digits;
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }
}
