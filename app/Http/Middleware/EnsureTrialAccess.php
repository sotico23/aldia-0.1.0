<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTrialAccess
{
    public function handle(Request $request, Closure $next, string $mode = 'write'): Response
    {
        $user = $request->user();

        if (! $user || $user->isTrialActive() || ! $user->isTrialExpired()) {
            return $next($request);
        }

        if ($mode !== 'always' && $request->isMethodSafe()) {
            return $next($request);
        }

        $message = 'Tu periodo de prueba ha finalizado. Actualiza tu plan para seguir editando.';

        if ($request->attributes->get(MarkApiRequest::ATTRIBUTE) === true) {
            return response()->json([
                'status' => 'error',
                'trial_expired' => true,
                'message' => $message,
                'errors' => [],
            ], 403);
        }

        return redirect()->route('planes.index')->with('warning', $message);
    }
}
