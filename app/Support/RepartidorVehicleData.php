<?php

namespace App\Support;

use App\Models\Repartidor;
use Illuminate\Validation\Rule;

class RepartidorVehicleData
{
    public const TIPOS = ['bicicleta', 'moto', 'auto', 'camioneta', 'pie'];

    public const FIELDS = [
        'vehiculo_tipo',
        'vehiculo_marca',
        'vehiculo_modelo',
        'vehiculo_anio',
        'vehiculo_color',
        'vehiculo_patente',
        'vehiculo_capacidad_carga',
    ];

    /**
     * Reglas de los datos descriptivos del vehículo personal.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function fieldRules(): array
    {
        return [
            'vehiculo_tipo' => ['nullable', 'string', Rule::in(self::TIPOS)],
            'vehiculo_marca' => ['nullable', 'string', 'max:100'],
            'vehiculo_modelo' => ['nullable', 'string', 'max:100'],
            'vehiculo_anio' => ['nullable', 'integer', 'min:1980', 'max:'.(now()->year + 1)],
            'vehiculo_color' => ['nullable', 'string', 'max:50'],
            'vehiculo_patente' => ['nullable', 'string', 'max:20'],
            'vehiculo_capacidad_carga' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return array_merge(self::fieldRules(), [
            'capacidad_max' => ['nullable', 'integer', 'min:1', 'max:999'],
            'fotos_vehiculo' => ['nullable', 'array', 'max:'.RepartidorVehiclePhotos::MAX],
            'fotos_vehiculo.*' => ['image', 'max:4096'],
            'vehiculo_fotos_eliminadas' => ['nullable', 'array'],
            'vehiculo_fotos_eliminadas.*' => ['string', 'max:255'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'vehiculo_tipo.in' => 'El tipo de vehículo seleccionado no es válido.',
            'vehiculo_anio.min' => 'El año del vehículo no es válido.',
            'vehiculo_anio.max' => 'El año del vehículo no es válido.',
            'vehiculo_capacidad_carga.numeric' => 'La capacidad de carga debe ser un número.',
            'capacidad_max.integer' => 'La capacidad máxima de pedidos debe ser un número entero.',
            'capacidad_max.min' => 'La capacidad máxima de pedidos debe ser al menos 1.',
            'fotos_vehiculo.max' => 'Puedes subir como máximo 5 fotos del vehículo.',
            'fotos_vehiculo.*.image' => 'Cada foto del vehículo debe ser una imagen.',
            'fotos_vehiculo.*.max' => 'Cada foto del vehículo no puede superar los 4 MB.',
        ];
    }

    public static function isPersonalField(string $key): bool
    {
        return in_array($key, self::FIELDS, true)
            || in_array($key, ['capacidad_max', 'fotos_vehiculo', 'vehiculo_fotos_eliminadas'], true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function payload(array $data): array
    {
        $payload = [];

        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];

            if ($value === '' || $value === null) {
                $payload[$field] = null;

                continue;
            }

            if ($field === 'vehiculo_patente') {
                $value = strtoupper(trim((string) $value));
            } elseif (in_array($field, ['vehiculo_marca', 'vehiculo_modelo', 'vehiculo_color', 'vehiculo_tipo'], true)) {
                $value = trim((string) $value);
            }

            $payload[$field] = $value;
        }

        return $payload;
    }

    /**
     * @return array<string, null>
     */
    public static function emptyPayload(): array
    {
        return array_fill_keys(self::FIELDS, null);
    }

    /**
     * Presentación homogénea del vehículo personal para API y admin.
     *
     * @return array<string, mixed>
     */
    public static function present(Repartidor $repartidor): array
    {
        return [
            'tipo' => $repartidor->vehiculo_tipo,
            'marca' => $repartidor->vehiculo_marca,
            'modelo' => $repartidor->vehiculo_modelo,
            'anio' => $repartidor->vehiculo_anio,
            'color' => $repartidor->vehiculo_color,
            'patente' => $repartidor->vehiculo_patente,
            'capacidad_carga' => $repartidor->vehiculo_capacidad_carga !== null
                ? (float) $repartidor->vehiculo_capacidad_carga
                : null,
            'fotos' => RepartidorVehiclePhotos::urls($repartidor->vehiculo_fotos),
            'usa_vehiculo_personal' => (bool) $repartidor->usa_vehiculo_personal,
            'capacidad_max' => (int) ($repartidor->capacidad_max ?? 1),
        ];
    }

    public static function parseBoolean(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (bool) $value;
        }

        $normalized = mb_strtolower(trim((string) $value));

        return match ($normalized) {
            '1', 'true', 'yes', 'si', 'sí' => true,
            '0', 'false', 'no' => false,
            default => null,
        };
    }
}
