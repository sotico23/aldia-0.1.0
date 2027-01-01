<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Http\Requests\Driver\RegisterFreelancerRequest;
use App\Http\Requests\Driver\RegisterSocialDriverRequest;
use App\Models\Repartidor;
use App\Models\User;
use App\Services\Driver\DriverRegistrationService;
use App\Support\RepartidorVehicleData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Controlador para el registro y aprobación de repartidores Freelancer.
 *
 * Flujo:
 *   1. POST /api/v1/driver/register  → crea User + Repartidor con approval_status = pending_approval
 *   2. Admin aprueba/rechaza desde el panel web (futuro endpoint admin)
 *   3. GET  /api/v1/driver/status    → el freelancer consulta su estado de aprobación
 */
class DriverRegistrationController extends Controller
{
    public function __construct(private readonly DriverRegistrationService $registration) {}

    public function invite(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->hasAnyRole(['Master', 'Super Admin'])
                || $actor->checkPermissionTo('delivery.repartidores.create', 'web'),
            403
        );

        $token = Str::random(64);
        $expiresAt = now()->addDay();

        DB::table('driver_invitations')->insert([
            'token_hash' => hash('sha256', $token),
            'owner_id' => $actor->getOwnerId(),
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'invitation_token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
        ], 201)->header('Cache-Control', 'no-store');
    }

    /**
     * POST /api/v1/driver/register
     *
     * Registro de repartidor Freelancer desde la app móvil.
     * No requiere autenticación previa — crea la cuenta en un solo paso.
     */
    public function register(RegisterFreelancerRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            DB::beginTransaction();

            $companyId = $this->registration->resolveCompanyId($validated['invitation_token'] ?? null);

            $user = (new User)->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'telefono' => $validated['telefono'],
                'rut' => $validated['rut'] ?? null,
                'creator_id' => $companyId,
                'owner_id' => $companyId,
                'is_active' => true,
                'has_explicit_role' => true,
            ]);
            $user->save();

            // Mismo servicio que el registro social: perfil pendiente, rol y
            // vinculación con la empresa. Aquí no hay perfil previo.
            $repartidor = $this->registration->registerProfile($user, $validated, $companyId);

            Log::info('driver.registration', [
                'user_id' => $user->id,
                'repartidor_id' => $repartidor->id,
                'vehiculo_tipo' => $validated['vehiculo_tipo'],
                'owner_id' => $user->owner_id,
                'source' => 'json',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Tu solicitud fue enviada. Recibirás una notificación cuando sea aprobada.',
                'data' => $this->registration->payload($user, $repartidor),
            ], 201);

        } catch (ValidationException $exception) {
            DB::rollBack();

            throw $exception;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('driver.registration.error', ['exception_type' => $e::class]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo completar el registro. Intenta de nuevo.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/driver/register-social
     *
     * Crea el legajo del usuario ya autenticado con Google/Facebook (token
     * Sanctum), usando exactamente las mismas reglas que el registro estándar.
     * Es idempotente: si el usuario ya tenía Repartidor (por ejemplo, creado
     * por OAuth antes de existir este endpoint), lo reutiliza. Un perfil ya
     * aprobado nunca se degrada a pending_approval.
     *
     * IMPORTANTE: esto NO otorga acceso a repartir; el estado sigue siendo
     * pending_approval hasta que Master apruebe la solicitud.
     */
    public function registerWithSocial(RegisterSocialDriverRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $existing = $this->registration->findProfile($user);

        try {
            DB::beginTransaction();

            // Si ya hay legajo, no se consume la invitación ni se cambia el
            // estado de aprobación: sólo se completan datos pendientes.
            $companyId = $existing === null
                ? $this->registration->resolveCompanyId($validated['invitation_token'] ?? null)
                : null;

            $repartidor = $this->registration->registerProfile($user, $validated, $companyId);

            Log::info('driver.registration', [
                'user_id' => $user->id,
                'repartidor_id' => $repartidor->id,
                'owner_id' => $user->owner_id,
                'source' => 'social',
                'reused' => $existing !== null,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Tu solicitud fue enviada. Recibirás una notificación cuando sea aprobada.',
                'data' => $this->registration->payload($user, $repartidor),
            ], 201);

        } catch (ValidationException $exception) {
            DB::rollBack();

            throw $exception;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('driver.registration.error', ['exception_type' => $e::class]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo completar el registro. Intenta de nuevo.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/driver/status
     *
     * Consulta el estado de aprobación del perfil (para freelancers en espera).
     * Requiere autenticación (Sanctum token).
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $repartidor = Repartidor::where('user_id', $user->id)->first();

        if (! $repartidor) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes un perfil de repartidor.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'approval_status' => $repartidor->approval_status,
                'driver_type' => $repartidor->driver_type,
                'is_online' => $repartidor->is_online,
                'rejected_reason' => $repartidor->rejected_reason,
                'capacidad_max' => (int) ($repartidor->capacidad_max ?? 1),
                'vehiculo' => RepartidorVehicleData::present($repartidor),
                'mensaje' => match ($repartidor->approval_status) {
                    'approved' => 'Tu perfil está aprobado. ¡Puedes comenzar a repartir!',
                    'pending_approval' => 'Tu solicitud está en revisión. Te notificaremos pronto.',
                    'rejected' => 'Tu solicitud fue rechazada. '.($repartidor->rejected_reason ?? ''),
                    default => 'Estado desconocido.',
                },
            ],
        ]);
    }
}
