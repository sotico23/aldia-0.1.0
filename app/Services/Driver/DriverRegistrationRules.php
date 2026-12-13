<?php

namespace App\Services\Driver;

/**
 * Reglas compartidas entre el registro estándar (JSON público) y el registro
 * con redes sociales (usuario ya autenticado vía OAuth).
 *
 * Así ambos flujos validan exactamente igual los campos del legajo y no se
 * duplican las reglas de negocio.
 */
class DriverRegistrationRules
{
    /** @return array<string, array<int, mixed>> */
    public static function shared(): array
    {
        return [
            'telefono' => ['required', 'string', 'max:20'],
            'rut' => ['nullable', 'string', 'max:12'],
            'vehiculo_tipo' => ['required', 'string', 'in:bicicleta,moto,auto,camioneta,pie'],
            'radio_km' => ['nullable', 'numeric', 'min:1', 'max:50'],
            'owner_id' => ['prohibited'],
            'invitation_token' => ['nullable', 'string', 'size:64'],
            'antecedentes_aceptados' => ['sometimes', 'accepted'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'email.unique' => 'Este correo ya está registrado. Inicia sesión para continuar tu solicitud.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'vehiculo_tipo.in' => 'Tipo de vehículo no válido.',
        ];
    }
}
