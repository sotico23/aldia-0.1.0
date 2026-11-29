<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\ShopSocialLoginController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OmitShopOAuthSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->attributes->get(ShopSocialLoginController::REQUEST_ATTRIBUTE) === true) {
            $response->headers->removeCookie(
                config('session.cookie'),
                config('session.path'),
                config('session.domain'),
            );
        }

        return $response;
    }
}
