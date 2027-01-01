<?php

namespace App\Services\Driver;

use App\Models\Repartidor;
use App\Models\User;
use App\Scopes\OwnerScope;
use App\Support\RepartidorVehicleData;
use App\Support\RepartidorVehiclePhotos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Lógica única de creación del legajo de un repartidor freelancer.
 *
 * La usan tanto POST /api/v1/driver/register (registro clásico) como
 * POST /api/v1/driver/register-social (usuario ya autenticado vía Google o
 * Facebook). Así no se duplican reglas y el estado de aprobación nunca se
 * puede saltar: todo perfil nuevo nace en pending_approval.
 */
class DriverRegistrationService
{
    /**
     * Consume un token de invitación de empresa (un solo uso).
     */
    public function resolveCompanyId(?string $token): ?int
    {
        if ($token === null || $token === '') {
            return null;
        }

        $invitation = DB::table('driver_invitations')
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now());

        $companyId = $invitation->lockForUpdate()->value('owner_id');
        if ($companyId === null || $invitation->delete() !== 1) {
            throw ValidationException::withMessages([
                'invitation_token' => 'La invitación es inválida o ya no está disponible.',
            ]);
        }

        return (int) $companyId;
    }

    public function findProfile(User $user): ?Repartidor
    {
        return Repartidor::withoutGlobalScope(OwnerScope::class)
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * Crea el perfil de repartidor pendiente de aprobación, o lo reutiliza
     * si el usuario ya tenía uno (idempotente para cuentas OAuth previas).
     *
     * Un perfil ya aprobado NUNCA se degrada a pending_approval.
     *
     * @param  array<string, mixed>  $validated
     */
    public function registerProfile(User $user, array $validated, ?int $companyId): Repartidor
    {
        if ($companyId !== null) {
            $user->forceFill([
                'creator_id' => $companyId,
                'owner_id' => $companyId,
            ])->save();
        } elseif ($user->owner_id === null || (int) $user->owner_id === 0) {
            $user->forceFill(['owner_id' => $user->id])->save();
        }

        $ownerId = (int) ($user->owner_id ?: $user->id);

        $rolRepartidor = Role::firstOrCreate(
            ['name' => Repartidor::defaultRole(), 'guard_name' => 'web'],
            ['owner_id' => null]
        );
        if (! $user->hasRole($rolRepartidor)) {
            $user->assignRole($rolRepartidor);
        }

        $repartidor = $this->findProfile($user);

        $applicationData = array_merge([
            'vehiculo_tipo' => $validated['vehiculo_tipo'],
            'radio_km' => $validated['radio_km'] ?? 10,
        ], RepartidorVehicleData::payload($validated));

        if (array_key_exists('usa_vehiculo_personal', $validated)) {
            $applicationData['usa_vehiculo_personal'] = (bool) $validated['usa_vehiculo_personal'];
        }

        if (isset($validated['capacidad_max']) && $validated['capacidad_max'] !== null) {
            $applicationData['capacidad_max'] = max(1, (int) $validated['capacidad_max']);
        }

        if (($validated['antecedentes_aceptados'] ?? false) === true) {
            $applicationData['antecedentes_aceptados_at'] = now();
        }
        if (isset($validated['telefono']) && ! $user->telefono) {
            $user->forceFill(['telefono' => $validated['telefono']])->save();
        }
        if (isset($validated['rut']) && ! $user->rut) {
            $user->forceFill(['rut' => $validated['rut']])->save();
        }

        if ($repartidor !== null) {
            // Cuenta OAuth creada antes de este endpoint: no duplicar el perfil
            // y no alterar un estado ya aprobado/rechazado.
            if ($repartidor->approval_status === Repartidor::APPROVAL_PENDING) {
                $repartidor->update($applicationData);
            }

            return $repartidor;
        }

        return Repartidor::create(array_merge([
            'owner_id' => $ownerId,
            'user_id' => $user->id,
            'driver_type' => Repartidor::TYPE_FREELANCER,
            'approval_status' => Repartidor::APPROVAL_PENDING,
            'is_online' => false,
            'estado' => 'offline',
            'capacidad_max' => 1,
        ], $applicationData));
    }

    /**
     * Envelope de datos idéntico para ambos flujos de registro.
     *
     * @return array<string, mixed>
     */
    public function payload(User $user, Repartidor $repartidor): array
    {
        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames()->values(),
            'owner_id' => $user->owner_id,
            'repartidor_id' => $repartidor->id,
            'approval_status' => $repartidor->approval_status,
            'driver_type' => $repartidor->driver_type,
            'usa_vehiculo_personal' => (bool) ($repartidor->usa_vehiculo_personal ?? false),
            'capacidad_max' => (int) ($repartidor->capacidad_max ?? 1),
            'vehiculo' => RepartidorVehicleData::present($repartidor),
            'vehiculo_fotos' => RepartidorVehiclePhotos::urls($repartidor->vehiculo_fotos),
        ];
    }
}
