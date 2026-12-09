<?php

namespace App\Http\Middleware;

use App\Models\SystemIntegration;
use App\Models\User;
use App\Scopes\OwnerScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyN8nApiKey
{
    public function handle(Request $request, Closure $next, string $scope = 'any'): Response
    {
        $apiKey = $request->header('X-API-Key');
        $businessId = $request->route('businessId') ?? $request->input('business_id');
        $requestedBusiness = is_int($businessId) || is_string($businessId) ? (string) $businessId : null;

        if (! $apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'API Key no proporcionada.',
            ], 401);
        }

        // 1) API key del tenant (`users.n8n_api_key`).
        $owner = $scope === 'global'
            ? null
            : User::withoutGlobalScope(OwnerScope::class)
                ->whereNotNull('n8n_api_key')
                ->get()
                ->first(function ($user) use ($apiKey) {
                    return hash_equals((string) $user->n8n_api_key, (string) $apiKey);
                });

        if ($owner) {
            abort_if($businessId !== null && (string) $owner->getOwnerId() !== $requestedBusiness, 403);

            return $next($request);
        }

        // 2) API key global de la integracion n8n (`system_integrations`).
        $integration = SystemIntegration::query()
            ->where('provider', 'n8n')
            ->where('is_active', true)
            ->get()
            ->first(function ($integration) use ($apiKey) {
                $key = (string) $integration->api_key;

                return $key !== '' && hash_equals($key, (string) $apiKey);
            });

        if ($integration) {
            abort_if(
                $businessId !== null
                    && ! in_array($requestedBusiness, array_map('strval', config('services.n8n.allowed_business_ids', [])), true),
                403
            );

            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'API Key inválida.',
        ], 401);
    }
}
