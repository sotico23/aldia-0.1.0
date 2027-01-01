<?php

namespace App\Support;

use App\Models\User;
use Closure;

class EmpleadoContact
{
    /**
     * País por defecto para nacionalidad y teléfono según el tenant.
     */
    public static function defaultCountryCode(?User $actor): string
    {
        $country = $actor?->country;

        if (blank($country) && $actor !== null) {
            $country = User::withoutGlobalScopes()
                ->whereKey($actor->getOwnerId())
                ->value('country');
        }

        return LatamCountries::resolveCode($country);
    }

    /**
     * Normaliza nacionalidad y teléfono, manteniendo el formato antiguo como respaldo.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, ?string $defaultCountry = null): array
    {
        $default = LatamCountries::resolveCode($defaultCountry);

        $hasNacionalidad = array_key_exists('nacionalidad', $data);
        $hasNacionalidadCodigo = array_key_exists('nacionalidad_codigo', $data);

        if ($hasNacionalidad || $hasNacionalidadCodigo) {
            $codigo = strtoupper(trim((string) ($data['nacionalidad_codigo'] ?? '')));
            $texto = trim((string) ($data['nacionalidad'] ?? ''));

            if ($codigo !== '') {
                $pais = LatamCountries::find($codigo);

                if ($pais !== null) {
                    $data['nacionalidad_codigo'] = $pais['code'];
                    $data['nacionalidad'] = $pais['nationality'];
                } else {
                    $data['nacionalidad_codigo'] = $codigo;
                }
            } else {
                $pais = $texto !== '' ? LatamCountries::findByText($texto) : null;

                if ($pais !== null) {
                    $data['nacionalidad_codigo'] = $pais['code'];
                    $data['nacionalidad'] = $pais['nationality'];
                } else {
                    $data['nacionalidad_codigo'] = null;
                    $data['nacionalidad'] = $texto !== '' ? $texto : null;
                }
            }
        }

        $hasPhoneNew = array_key_exists('telefono_pais', $data) || array_key_exists('telefono_numero', $data);
        $hasPhoneLegacy = array_key_exists('telefono', $data);

        if ($hasPhoneNew || $hasPhoneLegacy) {
            if ($hasPhoneNew) {
                $paisInput = strtoupper(trim((string) ($data['telefono_pais'] ?? '')));
                $digits = preg_replace('/\D+/', '', (string) ($data['telefono_numero'] ?? '')) ?? '';

                if ($digits === '') {
                    $data['telefono_pais'] = null;
                    $data['telefono_numero'] = null;
                    $data['telefono'] = null;
                } else {
                    $paisCode = $paisInput !== '' ? $paisInput : $default;
                    $data['telefono_pais'] = $paisCode;
                    $data['telefono_numero'] = $digits;
                    $data['telefono'] = LatamCountries::find($paisCode) !== null
                        ? LatamCountries::toE164($paisCode, $digits)
                        : null;
                }
            } else {
                $raw = trim((string) ($data['telefono'] ?? ''));

                if ($raw === '') {
                    $data['telefono_pais'] = null;
                    $data['telefono_numero'] = null;
                    $data['telefono'] = null;
                } else {
                    $parsed = LatamCountries::parsePhone($raw, $default);

                    if ($parsed !== null) {
                        $data['telefono_pais'] = $parsed['code'];
                        $data['telefono_numero'] = $parsed['local'];
                        $data['telefono'] = LatamCountries::toE164($parsed, $parsed['local']);
                    } else {
                        $data['telefono_pais'] = null;
                        $data['telefono_numero'] = null;
                        $data['telefono'] = $raw;
                    }
                }
            }
        }

        return $data;
    }

    /**
     * @return list<mixed>
     */
    public static function phoneNumberRules(Closure $countryCodeResolver): array
    {
        return [
            'nullable',
            'string',
            'max:20',
            function (string $attribute, mixed $value, Closure $fail) use ($countryCodeResolver): void {
                if ($value === null || $value === '') {
                    return;
                }

                if (! is_string($value) || ! ctype_digit($value)) {
                    $fail('El número de teléfono solo puede contener dígitos.');

                    return;
                }

                $pais = LatamCountries::find((string) $countryCodeResolver());

                if ($pais === null) {
                    $fail('Selecciona un país válido para el teléfono.');

                    return;
                }

                $length = strlen($value);

                if ($length < $pais['min_digits'] || $length > $pais['max_digits']) {
                    $message = $pais['min_digits'] === $pais['max_digits']
                        ? "El número local de {$pais['name']} debe tener {$pais['min_digits']} dígitos."
                        : "El número local de {$pais['name']} debe tener entre {$pais['min_digits']} y {$pais['max_digits']} dígitos.";

                    $fail($message);
                }
            },
        ];
    }
}
