<?php

use App\Support\NotificationSounds;

it('assigns customer message, purchase, and order status sounds without driver events', function () {
    expect(NotificationSounds::category('mensaje_chat_pedido'))->toBe('message')
        ->and(NotificationSounds::category('nueva_venta_pos'))->toBe('purchase')
        ->and(NotificationSounds::category('actualizacion_pedido'))->toBe('order_status')
        ->and(NotificationSounds::PLATFORM_EVENTS['eats'])->toHaveKeys(['message', 'purchase', 'order_status'])
        ->and(NotificationSounds::PLATFORM_EVENTS['eats'])->not->toHaveKey('assigned')
        ->and(NotificationSounds::PLATFORM_EVENTS['eats'])->not->toHaveKey('pool')
        ->and(NotificationSounds::PLATFORM_EVENTS['drivers'])->toHaveKeys(['assigned', 'pool']);
});
