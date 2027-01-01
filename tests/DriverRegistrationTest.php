<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Repartidor;
use App\Models\User;
use App\Services\Auth\ApiAuthService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(TestCase::class);

beforeEach(function () {
    config()->set('database.default', 'sqlite');
    config()->set('database.connections.sqlite.database', ':memory:');
    DB::purge('sqlite');
    config()->set('cache.default', 'array');

    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->string('country')->nullable();
        $table->timestamp('email_verified_at')->nullable();
        $table->rememberToken();
        $table->text('two_factor_secret')->nullable();
        $table->text('two_factor_recovery_codes')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
        $table->string('telefono')->nullable();
        $table->string('rut')->nullable();
        $table->string('referral_code')->nullable();
        $table->unsignedBigInteger('creator_id')->nullable();
        $table->unsignedBigInteger('owner_id')->nullable();
        $table->boolean('is_active')->default(false);
        $table->boolean('has_explicit_role')->default(false);
        $table->timestamp('banned_at')->nullable();
        $table->timestamps();
    });
    Schema::create('vehiculos', fn (Blueprint $table) => $table->id());
    Schema::create('conductores', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('empleado_id')->nullable();
    });
    foreach ([
        '2026_03_01_000001_create_master_app_configs_table.php',
        '2026_03_08_214259_create_permission_tables.php',
        '2026_05_31_210237_add_owner_id_to_roles_table.php',
        '2026_08_11_184328_create_repartidores_table.php',
        '2026_08_16_004058_add_capacidad_max_to_repartidores_table.php',
        '2026_11_06_200834_add_driver_type_to_repartidores_table.php',
        '2026_11_06_210000_add_documentos_to_repartidores_table.php',
        '2026_11_15_215610_add_driver_review_data_to_repartidores_table.php',
        '2026_12_09_101658_create_driver_invitations_table.php',
        '2026_12_13_000001_add_vehicle_assignment_fields.php',
        '2026_12_31_215917_add_personal_vehicle_fields_to_repartidores_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    User::withoutEvents(fn () => User::factory()->create([
        'id' => 10, 'name' => 'Comercio', 'email' => 'comercio@example.test',
        'country' => null, 'email_verified_at' => null, 'remember_token' => null,
        'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
    ]));
});

function freelancerRegistrationData(): array
{
    return ['name' => 'Nuevo Repartidor', 'email' => 'repartidor@example.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'telefono' => '+56912345678', 'vehiculo_tipo' => 'moto'];
}

test('un freelancer se registra sin empresa y queda activo para ingresar pero pendiente para repartir', function ($company) {
    $data = freelancerRegistrationData();
    if ($company !== 'omitted') {
        $data['owner_id'] = $company;
    }
    $response = $this->postJson('/api/v1/driver/register', $data)->assertCreated()
        ->assertJsonPath('success', true)->assertJsonPath('data.approval_status', Repartidor::APPROVAL_PENDING);
    $user = User::where('email', $data['email'])->firstOrFail();
    $driver = Repartidor::where('user_id', $user->id)->firstOrFail();
    expect($user->is_active)->toBeTrue()->and($user->creator_id)->toBeNull()
        ->and((int) $user->owner_id)->toBe($user->id)->and((int) $driver->owner_id)->toBe($user->id)
        ->and($user->hasRole(Repartidor::defaultRole()))->toBeTrue()
        ->and($user->hasRole('Super Admin'))->toBeFalse()
        ->and(Hash::check($data['password'], $user->password))->toBeTrue()
        ->and($driver->is_online)->toBeFalse();
    $response->assertJsonPath('data.owner_id', $user->id);
    expect(app(ApiAuthService::class)->accountStatus($user))->toBe([true, null]);
})->with(['omitted', null, '']);

test('una invitacion vincula al repartidor a la empresa y se consume una sola vez', function () {
    $company = User::findOrFail(10);
    $company->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
    $company->givePermissionTo(Permission::findOrCreate('delivery.repartidores.create'));
    Sanctum::actingAs($company);

    $token = $this->postJson(route('api.v1.driver.invitations.store'))->assertCreated()->json('invitation_token');
    auth()->forgetGuards();
    auth()->shouldUse('web');

    $this->postJson(route('api.v1.driver.register'), [...freelancerRegistrationData(), 'invitation_token' => $token])
        ->assertCreated()->assertJsonPath('data.owner_id', 10);

    $user = User::where('email', 'repartidor@example.test')->firstOrFail();
    expect((int) $user->creator_id)->toBe(10)
        ->and(Repartidor::where('user_id', $user->id)->firstOrFail()->approval_status)->toBe(Repartidor::APPROVAL_PENDING);

    $this->postJson(route('api.v1.driver.register'), [
        ...freelancerRegistrationData(),
        'email' => 'segundo@example.test',
        'invitation_token' => $token,
    ])->assertUnprocessable()->assertJsonValidationErrors('invitation_token');
});

test('guarda la aceptación de antecedentes enviada desde la app', function () {
    $this->postJson('/api/v1/driver/register', [
        ...freelancerRegistrationData(),
        'antecedentes_aceptados' => true,
        'radio_km' => 18,
    ])->assertCreated();

    $driver = Repartidor::whereHas('user', fn ($query) => $query->where('email', 'repartidor@example.test'))->firstOrFail();
    expect($driver->vehiculo_tipo)->toBe('moto')
        ->and((float) $driver->radio_km)->toBe(18.0)
        ->and($driver->antecedentes_aceptados_at)->not->toBeNull();
});

test('guarda el certificado de antecedentes penales en almacenamiento privado', function () {
    Storage::fake('public');
    Storage::fake('local');
    $user = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Repartidor', 'email' => 'documento@example.test', 'is_active' => true,
    ]));
    Role::findOrCreate(Repartidor::defaultRole(), 'web');
    $user->assignRole(Repartidor::defaultRole());
    Repartidor::create([
        'owner_id' => $user->id, 'user_id' => $user->id, 'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/driver/documents', [
        'tipo' => 'antecedentes_penales',
        'archivo' => UploadedFile::fake()->create('antecedentes-penales.pdf', 64, 'application/pdf'),
    ]);

    $response->assertOk()
        ->assertJsonPath('data.tipo', 'antecedentes_penales')
        ->assertJsonPath('data.url', '');
    $documento = Repartidor::where('user_id', $user->id)->firstOrFail()->documentos['antecedentes_penales'];
    expect($documento['disk'])->toBe('local');
    Storage::disk('local')->assertExists($documento['path']);
    Storage::disk('public')->assertMissing($documento['path']);
});

test('un codigo invalido devuelve validacion y no crea cuentas', function ($company) {
    $this->postJson('/api/v1/driver/register', [...freelancerRegistrationData(), 'owner_id' => $company])
        ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
    expect(User::count())->toBe(1)->and(Repartidor::count())->toBe(0);
})->with([99999, 0, 'invalido']);

test('registrar con atributos estrictos no descarta is_active ni provoca un error 500', function () {
    Model::preventSilentlyDiscardingAttributes();
    try {
        $this->postJson('/api/v1/driver/register', freelancerRegistrationData())->assertCreated();
    } finally {
        Model::preventSilentlyDiscardingAttributes(false);
    }
});

test('un correo repetido no duplica la solicitud', function () {
    $this->postJson('/api/v1/driver/register', freelancerRegistrationData())->assertCreated();
    $this->postJson('/api/v1/driver/register', freelancerRegistrationData())->assertUnprocessable()->assertJsonValidationErrors('email');
    expect(User::count())->toBe(2)->and(Repartidor::count())->toBe(1);
});

test('un fallo al crear el perfil revierte tambien el usuario', function () {
    Event::listen('eloquent.creating: '.Repartidor::class, fn () => throw new RuntimeException('Fallo de prueba'));
    $this->postJson('/api/v1/driver/register', freelancerRegistrationData())->assertStatus(500);
    expect(User::count())->toBe(1)->and(Repartidor::count())->toBe(0);
});

test('la pestaña de solicitudes usa la sesión web y el rol Master puede aprobar', function () {
    $this->withoutMiddleware(HandleInertiaRequests::class);
    $master = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Master', 'email' => 'master@example.test', 'is_active' => true,
    ]));
    Role::findOrCreate('Master', 'web');
    Role::findOrCreate(Repartidor::defaultRole(), 'web');
    $master->assignRole('Master');

    $driverUser = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Solicitante', 'email' => 'solicitante@example.test', 'is_active' => true,
        'owner_id' => 10,
    ]));
    $driver = Repartidor::create([
        'owner_id' => 10, 'user_id' => $driverUser->id, 'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
    ]);
    Event::fake();

    $this->actingAs($master)->getJson('/admin/repartidores/solicitudes')
        ->assertOk()->assertJsonPath('data.0.id', $driver->id);
    $this->postJson("/admin/repartidores/{$driver->id}/aprobar")
        ->assertOk()->assertJsonPath('data.approval_status', Repartidor::APPROVAL_APPROVED);

    expect($driver->fresh()->estado)->toBe('disponible')
        ->and($driverUser->fresh()->hasRole(Repartidor::defaultRole()))->toBeTrue();
});

test('Master puede revisar todos los datos y abrir documentos de una solicitud', function () {
    $this->withoutMiddleware(HandleInertiaRequests::class);
    Storage::fake('public');
    Storage::fake('local');
    $master = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Master', 'email' => 'master@example.test', 'is_active' => true,
    ]));
    Role::findOrCreate('Master', 'web');
    $master->assignRole('Master');
    $driverUser = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Solicitante', 'email' => 'solicitante@example.test', 'is_active' => true,
        'telefono' => '+56911112222', 'rut' => '12.345.678-9', 'owner_id' => 10,
    ]));
    $path = UploadedFile::fake()->create('cedula.png', 5, 'image/png')->store('driver-documents/'.$driverUser->id, 'public');
    $criminalRecordPath = UploadedFile::fake()->create('antecedentes.pdf', 10, 'application/pdf')->store('driver-documents/'.$driverUser->id, 'local');
    $vehiclePhotoPath = UploadedFile::fake()->image('moto-personal.jpg')->store('repartidores/10/vehiculo', 'public');
    $driver = Repartidor::create([
        'owner_id' => 10, 'user_id' => $driverUser->id, 'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
        'vehiculo_tipo' => 'moto', 'radio_km' => 18,
        'usa_vehiculo_personal' => true,
        'vehiculo_marca' => 'Honda', 'vehiculo_modelo' => 'CB 190',
        'vehiculo_anio' => 2022, 'vehiculo_color' => 'Rojo',
        'vehiculo_patente' => 'AB123CD',
        'vehiculo_capacidad_carga' => 45.5,
        'vehiculo_fotos' => [$vehiclePhotoPath],
        'capacidad_max' => 3,
        'antecedentes_aceptados_at' => now(),
        'documentos' => ['cedula_frontal' => [
            'tipo' => 'cedula_frontal', 'nombre' => 'cedula.png', 'path' => $path,
            'subido_at' => now()->toISOString(),
        ], 'antecedentes_penales' => [
            'tipo' => 'antecedentes_penales', 'nombre' => 'antecedentes.pdf', 'path' => $criminalRecordPath,
            'disk' => 'local', 'subido_at' => now()->toISOString(),
        ]],
    ]);

    $this->actingAs($master)->getJson("/admin/repartidores/{$driver->id}/detalle")
        ->assertOk()
        ->assertJsonPath('data.persona.nombre', 'Solicitante')
        ->assertJsonPath('data.vehiculo.tipo', 'moto')
        ->assertJsonPath('data.vehiculo.radio_km', '18.00')
        ->assertJsonPath('data.vehiculo.marca', 'Honda')
        ->assertJsonPath('data.vehiculo.modelo', 'CB 190')
        ->assertJsonPath('data.vehiculo.anio', 2022)
        ->assertJsonPath('data.vehiculo.color', 'Rojo')
        ->assertJsonPath('data.vehiculo.patente', 'AB123CD')
        ->assertJsonPath('data.vehiculo.capacidad_carga', 45.5)
        ->assertJsonPath('data.vehiculo.usa_vehiculo_personal', true)
        ->assertJsonPath('data.vehiculo.capacidad_max', 3)
        ->assertJsonCount(1, 'data.vehiculo.fotos')
        ->assertJsonPath('data.antecedentes.aceptados', true)
        ->assertJsonPath('data.documentos.0.tipo', 'cedula_frontal')
        ->assertJsonPath('data.documentos.1.tipo', 'antecedentes_penales')
        ->assertJsonMissingPath('data.persona.password');

    $this->actingAs($master)->getJson('/admin/repartidores/solicitudes')
        ->assertOk()
        ->assertJsonPath('data.0.vehiculo.marca', 'Honda')
        ->assertJsonPath('data.0.vehiculo.patente', 'AB123CD')
        ->assertJsonCount(1, 'data.0.vehiculo.fotos');

    $this->getJson("/admin/repartidores/{$driver->id}/documentos/cedula_frontal")
        ->assertOk()->assertHeader('content-type', 'image/png');
    $this->getJson("/admin/repartidores/{$driver->id}/documentos/antecedentes_penales")
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('un usuario con permisos administrativos pero sin rol Master no puede aprobar', function () {
    $this->withoutMiddleware(HandleInertiaRequests::class);
    $administrator = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Administrador', 'email' => 'admin@example.test', 'is_active' => true,
    ]));
    foreach (['admin.web-settings.viewAny', 'admin.usuarios.viewAny', 'admin.usuarios.edit'] as $permission) {
        $administrator->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    $driverUser = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Solicitante', 'email' => 'solicitante@example.test', 'is_active' => true,
        'owner_id' => 10,
    ]));
    $driver = Repartidor::create([
        'owner_id' => 10, 'user_id' => $driverUser->id, 'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
    ]);

    $this->actingAs($administrator)->getJson('/admin/repartidores/solicitudes')->assertOk();
    $this->getJson("/admin/repartidores/{$driver->id}/detalle")->assertForbidden();
    $this->getJson("/admin/repartidores/{$driver->id}/documentos/cedula_frontal")->assertForbidden();
    $this->postJson("/admin/repartidores/{$driver->id}/aprobar")
        ->assertForbidden()->assertJsonPath('message', 'Solo el rol Master puede revisar o aprobar solicitudes de repartidores.');
    $superAdmin = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'Super Admin', 'email' => 'super-admin@example.test', 'is_active' => true,
    ]));
    Role::findOrCreate('Super Admin', 'web');
    $superAdmin->assignRole('Super Admin');
    $this->actingAs($superAdmin)->postJson("/admin/repartidores/{$driver->id}/aprobar")->assertForbidden();
    $this->getJson("/admin/repartidores/{$driver->id}/detalle")->assertForbidden();

    Sanctum::actingAs($administrator);
    $this->postJson("/api/v1/admin/repartidores/{$driver->id}/aprobar")->assertForbidden();

    expect($driver->fresh()->approval_status)->toBe(Repartidor::APPROVAL_PENDING);
});

test('el registro freelancer guarda los datos del vehículo personal y la capacidad', function () {
    $this->postJson('/api/v1/driver/register', [
        ...freelancerRegistrationData(),
        'vehiculo_tipo' => 'auto',
        'usa_vehiculo_personal' => true,
        'vehiculo_marca' => 'Toyota',
        'vehiculo_modelo' => 'Yaris',
        'vehiculo_anio' => 2021,
        'vehiculo_color' => 'Gris',
        'vehiculo_patente' => 'xy987zw',
        'vehiculo_capacidad_carga' => 120.5,
        'capacidad_max' => 4,
    ])->assertCreated()
        ->assertJsonPath('data.capacidad_max', 4)
        ->assertJsonPath('data.vehiculo.usa_vehiculo_personal', true)
        ->assertJsonPath('data.vehiculo.marca', 'Toyota')
        ->assertJsonPath('data.vehiculo.modelo', 'Yaris')
        ->assertJsonPath('data.vehiculo.anio', 2021)
        ->assertJsonPath('data.vehiculo.color', 'Gris')
        ->assertJsonPath('data.vehiculo.patente', 'XY987ZW')
        ->assertJsonPath('data.vehiculo.capacidad_carga', 120.5)
        ->assertJsonPath('data.vehiculo.capacidad_max', 4);

    $driver = Repartidor::whereHas('user', fn ($query) => $query->where('email', 'repartidor@example.test'))->firstOrFail();

    expect($driver->vehiculo_tipo)->toBe('auto')
        ->and($driver->vehiculo_patente)->toBe('XY987ZW')
        ->and((float) $driver->vehiculo_capacidad_carga)->toBe(120.5)
        ->and($driver->capacidad_max)->toBe(4);
});

test('el registro sigue exigiendo el tipo de vehículo', function () {
    $data = freelancerRegistrationData();
    unset($data['vehiculo_tipo']);

    $this->postJson('/api/v1/driver/register', $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('vehiculo_tipo');
});

test('el estado del conductor devuelve vehículo personal, fotos y capacidad', function () {
    Storage::fake('public');
    $this->postJson('/api/v1/driver/register', [
        ...freelancerRegistrationData(),
        'vehiculo_tipo' => 'moto',
        'usa_vehiculo_personal' => true,
        'vehiculo_marca' => 'Honda',
        'vehiculo_patente' => 'ab123cd',
        'capacidad_max' => 3,
    ])->assertCreated();

    $user = User::where('email', 'repartidor@example.test')->firstOrFail();
    $driver = Repartidor::where('user_id', $user->id)->firstOrFail();
    $driver->update(['vehiculo_fotos' => ['repartidores/'.$driver->owner_id.'/vehiculo/foto.jpg']]);
    Storage::disk('public')->put('repartidores/'.$driver->owner_id.'/vehiculo/foto.jpg', 'contenido');
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/driver/status')
        ->assertOk()
        ->assertJsonPath('data.capacidad_max', 3)
        ->assertJsonPath('data.vehiculo.usa_vehiculo_personal', true)
        ->assertJsonPath('data.vehiculo.tipo', 'moto')
        ->assertJsonPath('data.vehiculo.marca', 'Honda')
        ->assertJsonPath('data.vehiculo.patente', 'AB123CD')
        ->assertJsonPath('data.vehiculo.capacidad_max', 3)
        ->assertJsonCount(1, 'data.vehiculo.fotos');
});

function socialDriverData(): array
{
    return ['telefono' => '+56999998888', 'vehiculo_tipo' => 'bicicleta'];
}

test('el registro social crea un freelancer pendiente con las mismas reglas que el registro normal', function () {
    $user = User::withoutEvents(fn () => User::factory()->create([
        'name' => 'OAuth User', 'email' => 'oauth@example.test', 'is_active' => true,
    ]));
    Sanctum::actingAs($user);

    $response = $this->postJson(route('api.v1.driver.register-social'), [
        ...socialDriverData(),
        'rut' => '12.345.678-9',
        'radio_km' => 18,
        'antecedentes_aceptados' => true,
    ])->assertCreated()
        ->assertJsonPath('data.approval_status', Repartidor::APPROVAL_PENDING)
        ->assertJsonPath('data.driver_type', Repartidor::TYPE_FREELANCER)
        ->assertJsonPath('data.owner_id', $user->id)
        ->assertJsonPath('data.user_id', $user->id);

    $driver = Repartidor::where('user_id', $user->id)->firstOrFail();
    expect($driver->vehiculo_tipo)->toBe('bicicleta')
        ->and((float) $driver->radio_km)->toBe(18.0)
        ->and($driver->antecedentes_aceptados_at)->not->toBeNull()
        ->and($user->fresh()->hasRole(Repartidor::defaultRole()))->toBeTrue()
        ->and($response->json('data.roles'))->toContain(Repartidor::defaultRole());
});

test('el registro social es idempotente para cuentas OAuth creadas antes de este endpoint', function () {
    $user = User::withoutEvents(fn () => User::factory()->create([
        'email' => 'oauth-antiguo@example.test', 'is_active' => true,
    ]));
    $existing = Repartidor::create([
        'owner_id' => $user->id, 'user_id' => $user->id, 'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
        'vehiculo_tipo' => 'moto',
    ]);
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.driver.register-social'), socialDriverData())
        ->assertCreated()->assertJsonPath('data.repartidor_id', $existing->id);
    $this->postJson(route('api.v1.driver.register-social'), socialDriverData())
        ->assertCreated()->assertJsonPath('data.repartidor_id', $existing->id);

    expect(Repartidor::withoutGlobalScope(\App\Scopes\OwnerScope::class)
        ->where('user_id', $user->id)->count())->toBe(1);
});

test('el registro social no degrada un perfil ya aprobado', function () {
    $user = User::withoutEvents(fn () => User::factory()->create([
        'email' => 'oauth-aprobado@example.test', 'is_active' => true,
    ]));
    $driver = Repartidor::create([
        'owner_id' => $user->id, 'user_id' => $user->id, 'estado' => 'disponible',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_APPROVED,
        'vehiculo_tipo' => 'auto',
    ]);
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.driver.register-social'), socialDriverData())
        ->assertCreated()->assertJsonPath('data.approval_status', Repartidor::APPROVAL_APPROVED);

    expect($driver->fresh()->approval_status)->toBe(Repartidor::APPROVAL_APPROVED)
        ->and($driver->fresh()->vehiculo_tipo)->toBe('auto');
});

test('el codigo de empresa del registro social se vincula y se consume una sola vez', function () {
    $company = User::findOrFail(10);
    $company->forceFill(['is_active' => true, 'owner_id' => 10])->save();
    $token = str_repeat('b', 64);
    DB::table('driver_invitations')->insert([
        'token_hash' => hash('sha256', $token),
        'owner_id' => 10,
        'expires_at' => now()->addDay(),
    ]);

    $user = User::withoutEvents(fn () => User::factory()->create([
        'email' => 'oauth-empresa@example.test', 'is_active' => true,
    ]));
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.driver.register-social'), [
        ...socialDriverData(), 'invitation_token' => $token,
    ])->assertCreated()->assertJsonPath('data.owner_id', 10);

    expect((int) $user->fresh()->creator_id)->toBe(10)
        ->and((int) Repartidor::where('user_id', $user->id)->firstOrFail()->owner_id)->toBe(10);

    $otro = User::withoutEvents(fn () => User::factory()->create([
        'email' => 'oauth-empresa-2@example.test', 'is_active' => true,
    ]));
    Sanctum::actingAs($otro);
    $this->postJson(route('api.v1.driver.register-social'), [
        ...socialDriverData(), 'invitation_token' => $token,
    ])->assertUnprocessable()->assertJsonValidationErrors('invitation_token');
});

test('el registro social valida los mismos campos y rechaza owner_id', function () {
    $user = User::withoutEvents(fn () => User::factory()->create([
        'email' => 'oauth-invalido@example.test', 'is_active' => true,
    ]));
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.driver.register-social'), [
        ...socialDriverData(), 'owner_id' => 10,
    ])->assertUnprocessable()->assertJsonValidationErrors('owner_id');

    $this->postJson(route('api.v1.driver.register-social'), [
        ...socialDriverData(), 'vehiculo_tipo' => 'nave', 'radio_km' => 99,
    ])->assertUnprocessable()->assertJsonValidationErrors(['vehiculo_tipo', 'radio_km']);

    expect(Repartidor::count())->toBe(0);
});
