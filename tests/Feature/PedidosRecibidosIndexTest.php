<?php

use App\Models\Pedido;
use App\Models\PublicProfile;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    $this->owner = User::factory()->create();

    $this->owner->givePermissionTo(Permission::firstOrCreate([
        'name' => 'comercial.oportunidades.viewAny',
        'guard_name' => 'web',
    ]));

    $this->profile = PublicProfile::factory()->create([
        'user_id' => $this->owner->id,
        'owner_id' => $this->owner->getOwnerId(),
        'slug' => 'tienda-pedidos-'.$this->owner->id,
        'is_active' => true,
    ]);
});

test('separa los pedidos en proceso de los entregados y en ruta', function () {
    $estados = ['entregado', 'pendiente', 'enviado', 'preparando', 'confirmado', 'cancelado'];

    foreach ($estados as $indice => $estado) {
        $pedido = Pedido::factory()->create([
            'owner_id' => $this->owner->getOwnerId(),
            'user_id' => $this->owner->id,
            'public_profile_id' => $this->profile->id,
            'estado' => $estado,
        ]);

        $pedido->created_at = now()->subMinutes($indice);
        $pedido->save();
    }

    $this->actingAs($this->owner)->get(route('pedidos-recibidos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/PedidosRecibidos/Index')
            ->where('pedidosEnProceso.total', 3)
            ->where('pedidosFinalizados.total', 3)
            ->has('pedidosEnProceso.data', 3)
            ->has('pedidosFinalizados.data', 3)
            ->where('pedidosEnProceso.data.0.estado', 'pendiente')
            ->where('pedidosFinalizados.data.0.estado', 'entregado')
            ->where('pedidosFinalizados.data.2.estado', 'cancelado'));
});

test('cada bloque respeta el filtro por estado', function () {
    foreach (['pendiente', 'preparando', 'entregado'] as $estado) {
        Pedido::factory()->create([
            'owner_id' => $this->owner->getOwnerId(),
            'user_id' => $this->owner->id,
            'public_profile_id' => $this->profile->id,
            'estado' => $estado,
        ]);
    }

    $this->actingAs($this->owner)
        ->get(route('pedidos-recibidos.index', ['estado' => 'entregado']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pedidosEnProceso.total', 0)
            ->where('pedidosFinalizados.total', 1)
            ->has('pedidosEnProceso.data', 0)
            ->has('pedidosFinalizados.data', 1));
});
