<?php

namespace App\Http\Requests\Backend;

use App\Models\Almacen;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\RoleDelegationService;
use App\Support\EmpleadoContact;
use App\Support\LatamCountries;
use App\Support\RepartidorVehicleData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $actor = $this->user() ?? auth()->user();

        $this->merge(EmpleadoContact::normalize(
            $this->all(),
            EmpleadoContact::defaultCountryCode($actor instanceof User ? $actor : null),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user() ?? auth()->user();
        $ownerId = $user?->getOwnerId();
        $roleDelegation = app(RoleDelegationService::class);
        $selectableRoleIds = $user
            ? $roleDelegation->selectableEmployeeRoles($user)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()
            : [];

        return array_merge([
            'nombre' => ['required', 'string', 'max:255'],
            'apellido' => ['required', 'string', 'max:255'],
            'foto' => ['nullable', 'image', 'max:2048'],
            'rut' => ['nullable', 'string', 'max:20', Rule::unique('empleados', 'rut')],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('empleados', 'email'),
                Rule::unique('users', 'email'),
            ],
            'telefono' => ['nullable', 'string', 'max:50'],
            'telefono_pais' => ['nullable', 'string', Rule::in(LatamCountries::codes())],
            'telefono_numero' => EmpleadoContact::phoneNumberRules(fn (): mixed => $this->input('telefono_pais')),
            'fecha_nacimiento' => ['nullable', 'date'],
            'nacionalidad' => ['nullable', 'string', 'max:100'],
            'nacionalidad_codigo' => ['nullable', 'string', Rule::in(LatamCountries::codes())],
            'estado_civil' => ['nullable', 'string', 'max:50'],
            'direccion' => ['nullable', 'string'],
            'comuna' => ['nullable', 'string', 'max:100'],
            'cargo' => ['nullable', 'string', 'max:100'],
            'departamento' => ['nullable', 'string', 'max:100'],
            'almacen_id' => [
                'nullable',
                'exists:almacenes,id',
                Rule::in(Almacen::where('owner_id', $ownerId)->pluck('id')),
            ],
            'fecha_contratacion' => ['nullable', 'date'],
            'tipo_contrato' => ['nullable', 'string', 'max:50'],
            'salario' => ['nullable', 'numeric', 'min:0'],
            'sueldo_liquido_pactado' => ['nullable', 'numeric', 'min:0'],
            'afp' => ['nullable', 'string', 'max:100'],
            'sistema_salud' => ['nullable', 'string', 'max:100'],
            'isapre_nombre' => ['nullable', 'string', 'max:100'],
            'banco_nombre' => ['nullable', 'string', 'max:100'],
            'banco_tipo_cuenta' => ['nullable', 'string', 'max:100'],
            'banco_numero_cuenta' => ['nullable', 'string', 'max:100'],
            'hora_entrada' => ['nullable', 'date_format:H:i'],
            'hora_salida' => ['nullable', 'date_format:H:i'],
            'estado' => ['required', 'string', 'max:50'],
            'notas' => ['nullable', 'string'],
            'crear_usuario' => ['nullable', 'boolean'],
            'es_repartidor' => [
                'nullable',
                'boolean',
                function (string $attribute, mixed $value, \Closure $fail) use ($user, $roleDelegation): void {
                    if ($value && $user && ! $roleDelegation->canAssignDriverRole($user)) {
                        $fail('No tienes permiso para habilitar usuarios como repartidor.');
                    }
                },
            ],
            'usa_vehiculo_personal' => ['nullable', 'boolean'],
            'vehiculo_id' => [
                'nullable',
                'integer',
                Rule::in(
                    Vehiculo::where('owner_id', $ownerId)
                        ->where('estado', 'disponible')
                        ->pluck('id')
                        ->all()
                ),
            ],
            'password' => ['nullable', 'string', 'min:6'],
            'rol_id' => [
                Rule::excludeIf(fn () => $this->boolean('es_repartidor')),
                Rule::requiredIf(fn () => $this->boolean('crear_usuario') && ! $this->boolean('es_repartidor')),
                'nullable',
                'integer',
                'exists:roles,id',
                Rule::in($selectableRoleIds),
            ],
        ], RepartidorVehicleData::rules());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'nombre.required' => 'El nombre es obligatorio.',
            'apellido.required' => 'El apellido es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'El correo electrónico debe ser válido.',
            'email.unique' => 'Este correo ya está registrado.',
            'almacen_id.exists' => 'El almacén seleccionado no existe.',
            'rol_id.required' => 'El rol es obligatorio cuando se crea un usuario.',
            'rol_id.exists' => 'El rol seleccionado no existe.',
            'rol_id.in' => 'El rol seleccionado no está disponible dentro de tu alcance.',
            'vehiculo_id.in' => 'El vehículo seleccionado no está disponible o no pertenece a tu empresa.',
            'telefono_pais.in' => 'El país del teléfono seleccionado no es válido.',
            'nacionalidad_codigo.in' => 'La nacionalidad seleccionada no es válida.',
        ], RepartidorVehicleData::messages());
    }
}
