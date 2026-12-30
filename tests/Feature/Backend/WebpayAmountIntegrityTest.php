<?php

use App\Http\Controllers\Backend\WebpayController;
use App\Models\Pedido;
use App\Models\User;
use App\Services\WebpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('ignores client-supplied amount when pedido_id is provided to WebpayController::pay', function () {
    $owner = User::factory()->create();
    $pedido = Pedido::factory()->create([
        'owner_id' => $owner->id,
        'total' => 25000,
    ]);

    $mockService = Mockery::mock(WebpayService::class);
    $mockService->shouldReceive('createTransaction')
        ->once()
        ->withArgs(function (string $buyOrder, string $sessionId, float $amount) {
            return $amount === 25000.0;
        })
        ->andReturn(new class
        {
            public function getToken(): string
            {
                return 'mock-token';
            }

            public function getUrl(): string
            {
                return 'https://webpay.example.test/redirect';
            }
        });

    $this->app->instance(WebpayService::class, $mockService);

    $this->actingAs($owner)
        ->post(action([WebpayController::class, 'pay']), [
            'invoice_id' => 'INV-1',
            'pedido_id' => $pedido->id,
            'amount' => 1,
        ])
        ->assertOk();
});
