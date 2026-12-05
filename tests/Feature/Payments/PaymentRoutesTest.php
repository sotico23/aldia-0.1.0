<?php

use Illuminate\Support\Facades\Route;

test('las rutas de PayPal no están duplicadas', function () {
    $counts = collect(Route::getRoutes()->getRoutes())
        ->pluck('action.as')
        ->filter()
        ->countBy();

    expect($counts->get('paypal.pay'))->toBe(1)
        ->and($counts->get('paypal.success'))->toBe(1)
        ->and($counts->get('paypal.cancel'))->toBe(1);
});

test('las rutas de pago de la APK están registradas', function () {
    expect(Route::has('webpay.pay.pedido'))->toBeTrue()
        ->and(Route::has('api.marketplace.payment-methods'))->toBeTrue()
        ->and(Route::has('api.marketplace.orders.payment'))->toBeTrue()
        ->and(Route::has('api.marketplace.payment.return'))->toBeTrue();
});
