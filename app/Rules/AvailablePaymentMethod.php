<?php

namespace App\Rules;

use App\Services\PaymentGatewayResolver;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida que el método de pago esté disponible para el tenant de la tienda.
 *
 * Centraliza la lógica que antes estaba duplicada entre el checkout web y la
 * API de la APK. Los alias de la app ("Mercado Pago", "Tarjeta de débito",
 * etc.) se normalizan al identificador del gateway antes de validar.
 */
class AvailablePaymentMethod implements ValidationRule
{
    public function __construct(private readonly Closure|int $storeUserId) {}

    private function resolveStoreUserId(): int
    {
        $userId = $this->storeUserId;

        return (int) ($userId instanceof Closure ? $userId() : $userId);
    }

    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return match ($normalized) {
            'mercado pago', 'mercadopago', 'mp' => 'mercadopago',
            'tarjeta de débito', 'tarjeta de crédito', 'webpay plus' => 'webpay',
            'efectivo', 'cash' => 'efectivo',
            'transferencia', 'transferencia bancaria' => 'transferencia',
            'binance', 'binance pay', 'binance_pay' => 'binance_pay',
            'cripto', 'crypto', 'criptomonedas', 'billeteras cripto' => 'cripto',
            default => $normalized,
        };
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value) {
            return;
        }

        $allowed = app(PaymentGatewayResolver::class)->availableStorefrontMethodsForOwner($this->resolveStoreUserId());

        if (! in_array($value, $allowed, true)) {
            $fail('El método de pago seleccionado no está disponible para esta tienda.');
        }
    }
}
