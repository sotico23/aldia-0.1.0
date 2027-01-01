<?php

use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function giveRepartidorPermissions(User $user, array $actions = ['viewAny', 'view', 'create', 'edit']): void
{
    $permissions = array_map(
        fn ($a) => Permission::firstOrCreate(['name' => "delivery.repartidores.{$a}"], ['guard_name' => 'web']),
        $actions
    );

    $user->givePermissionTo($permissions);
}

function createAdminWithoutRole(): User
{
    $user = User::factory()->create();

    $user->syncRoles([]);

    return $user;
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Repartidor', 'guard_name' => 'web']);

    // Primer usuario creado se convierte en Super Admin; se crea un dummy
    // para absorber ese rol y que los demas usuarios queden en niveles bajos.
    User::factory()->create(['email' => 'dummy-setup@test.local']);

    $this->admin = createAdminWithoutRole();

    $this->candidato = User::factory()->create([
        'creator_id' => $this->admin->id,
        'has_explicit_role' => true,
    ]);
});

test('index requiere el permiso de ver repartidores', function () {
    $this->actingAs($this->admin)->get('/repartidores')->assertForbidden();

    giveRepartidorPermissions($this->admin, ['viewAny']);

    $this->actingAs($this->admin)
        ->get('/repartidores')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Backend/Repartidores/Index')
            ->has('repartidores')
            ->has('candidatos')
            ->where('candidatos.0.id', $this->candidato->id));
});

test('store crea el repartidor y vincula el rol al usuario', function () {
    giveRepartidorPermissions($this->admin);

    $this->actingAs($this->admin)->post('/repartidores', [
        'user_id' => $this->candidato->id,
        'estado' => 'disponible',
        'radio_km' => 8.5,
        'capacidad_max' => 4,
    ])->assertRedirect();

    $repartidor = Repartidor::where('user_id', $this->candidato->id)->first();

    expect($repartidor)->not->toBeNull()
        ->and((int) $repartidor?->owner_id)->toBe($this->admin->id)
        ->and($repartidor?->estado)->toBe('disponible')
        ->and((float) $repartidor?->radio_km)->toBe(8.5)
        ->and((int) $repartidor?->capacidad_max)->toBe(4)
        ->and($this->candidato->hasRole('Repartidor'))->toBeTrue();
});

test('store rechaza un usuario que ya tiene perfil de repartidor', function () {
    giveRepartidorPermissions($this->admin);

    Repartidor::factory()->create([
        'owner_id' => $this->admin->id,
        'user_id' => $this->candidato->id,
    ]);

    $this->actingAs($this->admin)->post('/repartidores', [
        'user_id' => $this->candidato->id,
        'estado' => 'disponible',
        'radio_km' => 10,
        'capacidad_max' => 5,
    ])->assertSessionHasErrors('user_id');

    expect(Repartidor::count())->toBe(1);
});

test('store rechaza un usuario de otra empresa', function () {
    giveRepartidorPermissions($this->admin);

    $otroOwner = createAdminWithoutRole();
    $usuarioAjeno = User::factory()->create([
        'creator_id' => $otroOwner->id,
        'has_explicit_role' => true,
    ]);

    $this->actingAs($this->admin)->post('/repartidores', [
        'user_id' => $usuarioAjeno->id,
        'estado' => 'disponible',
        'radio_km' => 10,
        'capacidad_max' => 5,
    ])->assertForbidden();
});

test('update modifica estado, radio y capacidad del repartidor', function () {
    giveRepartidorPermissions($this->admin);

    $repartidor = Repartidor::factory()->create([
        'owner_id' => $this->admin->id,
        'user_id' => $this->candidato->id,
        'estado' => 'offline',
        'radio_km' => 10,
        'capacidad_max' => 5,
    ]);

    $this->actingAs($this->admin)->put("/repartidores/{$repartidor->id}", [
        'estado' => 'ocupado',
        'radio_km' => 15,
        'capacidad_max' => 8,
    ])->assertRedirect();

    $repartidor->refresh();

    expect($repartidor->estado)->toBe('ocupado')
        ->and((float) $repartidor->radio_km)->toBe(15.0)
        ->and((int) $repartidor->capacidad_max)->toBe(8);
});

test('index muestra los repartos activos de cada repartidor', function () {
    giveRepartidorPermissions($this->admin);

    $zona = Zone::factory()->create([
        'owner_id' => $this->admin->id,
        'name' => 'Centro',
        'lat' => -33.4489,
        'lng' => -70.6693,
        'radio_km' => 10,
        'capacidad_max' => 10,
    ]);

    $repartidor = Repartidor::factory()->create([
        'owner_id' => $this->admin->id,
        'user_id' => $this->candidato->id,
        'estado' => 'disponible',
        'lat' => -33.4489,
        'lng' => -70.6693,
        'radio_km' => 10,
        'capacidad_max' => 5,
    ]);

    Pedido::factory()->create([
        'owner_id' => $this->admin->id,
        'user_id' => $this->admin->id,
        'estado' => 'preparando',
        'destino_lat' => -33.452,
        'destino_lng' => -70.665,
    ]);

    Artisan::call('delivery:auto-assign');

    $this->actingAs($this->admin)
        ->get('/repartidores')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('repartidores', 1)
            ->where('repartidores.0.user_id', $repartidor->user_id)
            ->where('repartidores.0.pedidos_activos', 1)
            ->where('repartidores.0.capacidad_max', (int) $repartidor->capacidad_max));
});

test('store crea repartidor con vehículo personal, fotos y capacidad', function () {
    Storage::fake('public');
    giveRepartidorPermissions($this->admin);

    $this->actingAs($this->admin)->post('/repartidores', [
        'user_id' => $this->candidato->id,
        'estado' => 'disponible',
        'radio_km' => 10,
        'capacidad_max' => 3,
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'moto',
        'vehiculo_marca' => 'Honda',
        'vehiculo_modelo' => 'CB 190',
        'vehiculo_anio' => 2022,
        'vehiculo_color' => 'Rojo',
        'vehiculo_patente' => 'ab123cd',
        'vehiculo_capacidad_carga' => 45.5,
        'fotos_vehiculo' => [
            UploadedFile::fake()->image('vehiculo-1.jpg'),
            UploadedFile::fake()->image('vehiculo-2.jpg'),
        ],
    ])->assertRedirect();

    $repartidor = Repartidor::where('user_id', $this->candidato->id)->firstOrFail();
    $fotos = $repartidor->vehiculo_fotos ?? [];

    expect($repartidor->usa_vehiculo_personal)->toBeTrue()
        ->and($repartidor->vehiculo_tipo)->toBe('moto')
        ->and($repartidor->vehiculo_marca)->toBe('Honda')
        ->and($repartidor->vehiculo_modelo)->toBe('CB 190')
        ->and($repartidor->vehiculo_anio)->toBe(2022)
        ->and($repartidor->vehiculo_color)->toBe('Rojo')
        ->and($repartidor->vehiculo_patente)->toBe('AB123CD')
        ->and((float) $repartidor->vehiculo_capacidad_carga)->toBe(45.5)
        ->and($repartidor->capacidad_max)->toBe(3)
        ->and($fotos)->toHaveCount(2);

    foreach ($fotos as $foto) {
        Storage::disk('public')->assertExists($foto);
    }

    $this->actingAs($this->admin)
        ->get('/repartidores')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('repartidores.0.usa_vehiculo_personal', true)
            ->where('repartidores.0.vehiculo_marca', 'Honda')
            ->where('repartidores.0.vehiculo_patente', 'AB123CD')
            ->where('repartidores.0.capacidad_max', 3)
            ->has('repartidores.0.vehiculo_fotos', 2));
});

test('update gestiona vehículo personal, reemplaza fotos y limpia al desactivarlo', function () {
    Storage::fake('public');
    giveRepartidorPermissions($this->admin);

    $rutaInicial = 'repartidores/'.$this->admin->getOwnerId().'/vehiculo/inicial.jpg';
    Storage::disk('public')->put($rutaInicial, 'contenido');

    $repartidor = Repartidor::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'user_id' => $this->candidato->id,
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'auto',
        'vehiculo_marca' => 'Kia',
        'vehiculo_patente' => 'INICIAL',
        'vehiculo_fotos' => [$rutaInicial],
        'capacidad_max' => 2,
    ]);

    $this->actingAs($this->admin)->put("/repartidores/{$repartidor->id}", [
        'estado' => 'disponible',
        'radio_km' => 12,
        'capacidad_max' => 4,
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'camioneta',
        'vehiculo_marca' => 'Nissan',
        'vehiculo_modelo' => 'NP300',
        'vehiculo_anio' => 2023,
        'vehiculo_color' => 'Blanco',
        'vehiculo_patente' => 'nueva99',
        'vehiculo_capacidad_carga' => 800,
        'vehiculo_fotos_eliminadas' => [$rutaInicial],
        'fotos_vehiculo' => [UploadedFile::fake()->image('nueva.jpg')],
    ])->assertRedirect();

    $repartidor->refresh();
    $fotos = $repartidor->vehiculo_fotos ?? [];

    expect($repartidor->vehiculo_tipo)->toBe('camioneta')
        ->and($repartidor->vehiculo_marca)->toBe('Nissan')
        ->and($repartidor->vehiculo_patente)->toBe('NUEVA99')
        ->and((float) $repartidor->vehiculo_capacidad_carga)->toBe(800.0)
        ->and($repartidor->capacidad_max)->toBe(4)
        ->and($fotos)->toHaveCount(1)
        ->and($fotos[0])->not->toBe($rutaInicial);

    Storage::disk('public')->assertMissing($rutaInicial);
    Storage::disk('public')->assertExists($fotos[0]);

    $rutaNueva = $fotos[0];

    $this->actingAs($this->admin)->put("/repartidores/{$repartidor->id}", [
        'estado' => 'offline',
        'radio_km' => 12,
        'capacidad_max' => 5,
        'usa_vehiculo_personal' => false,
    ])->assertRedirect();

    $repartidor->refresh();

    expect($repartidor->usa_vehiculo_personal)->toBeFalse()
        ->and($repartidor->vehiculo_tipo)->toBeNull()
        ->and($repartidor->vehiculo_marca)->toBeNull()
        ->and($repartidor->vehiculo_patente)->toBeNull()
        ->and($repartidor->vehiculo_fotos)->toBe([])
        ->and($repartidor->capacidad_max)->toBe(5);

    Storage::disk('public')->assertMissing($rutaNueva);
});

test('update rechaza superar el máximo de fotos del vehículo', function () {
    Storage::fake('public');
    giveRepartidorPermissions($this->admin);

    $fotos = [];
    for ($i = 1; $i <= 4; $i++) {
        $ruta = 'repartidores/'.$this->admin->getOwnerId().'/vehiculo/'.$i.'.jpg';
        Storage::disk('public')->put($ruta, 'contenido');
        $fotos[] = $ruta;
    }

    $repartidor = Repartidor::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'user_id' => $this->candidato->id,
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'auto',
        'vehiculo_fotos' => $fotos,
    ]);

    $this->actingAs($this->admin)->putJson("/repartidores/{$repartidor->id}", [
        'estado' => 'disponible',
        'radio_km' => 10,
        'capacidad_max' => 2,
        'usa_vehiculo_personal' => true,
        'fotos_vehiculo' => [
            UploadedFile::fake()->image('5.jpg'),
            UploadedFile::fake()->image('6.jpg'),
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('fotos_vehiculo');

    expect($repartidor->fresh()->vehiculo_fotos)->toHaveCount(4);
});
