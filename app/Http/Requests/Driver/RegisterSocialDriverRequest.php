<?php

namespace App\Http\Requests\Driver;

use App\Services\Driver\DriverRegistrationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del legajo enviados por un usuario ya autenticado con Google/Facebook.
 * El nombre y el correo vienen del proveedor OAuth, por eso no se piden aquí.
 */
class RegisterSocialDriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return DriverRegistrationRules::shared();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return DriverRegistrationRules::messages();
    }
}
