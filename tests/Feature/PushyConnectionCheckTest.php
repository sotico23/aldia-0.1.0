<?php

use App\Services\SystemSettingsConnectionCheck;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('checks the Eats Pushy group with the customer app secret', function () {
    Http::fake([
        'https://api.pushy.me/topics/redcliente-connection-check*' => Http::response([
            'subscribers' => 0,
        ]),
    ]);

    $result = app(SystemSettingsConnectionCheck::class)->check('pushy_eats', [
        'PUSHY_EATS_SECRET_API_KEY' => 'eats-secret-api-key',
    ]);

    expect($result)->toBe('Pushy aceptó la clave de la aplicación.');
    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return parse_url($request->url(), PHP_URL_PATH) === '/topics/redcliente-connection-check'
            && ($query['api_key'] ?? null) === 'eats-secret-api-key';
    });
});
