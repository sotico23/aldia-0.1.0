<?php

use App\Models\CafFolio;
use App\Models\ConfiguracionSii;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

test('SII requires a session and module permission', function () {
    $this->get(route('sii.index'))->assertRedirect(route('login'));
    $this->post(route('sii.token.refrescar'))->assertRedirect(route('login'));

    $user = User::factory()->create();
    $user->syncRoles([]);
    $this->actingAs($user)->get(route('sii.index'))->assertForbidden();
});

test('read-only SII users cannot change settings or request a token', function (string $route) {
    $user = User::factory()->create();
    $user->syncRoles([]);
    $user->givePermissionTo(Permission::findOrCreate('finanzas.sii.viewAny'));

    $this->actingAs($user)->post(route($route))->assertForbidden();
})->with([
    'sii.caf.store',
    'sii.config.save',
    'sii.config.certificado.update',
    'sii.config.certificado.probar',
    'sii.config.emisor.update',
    'sii.config.ambiente.update',
    'sii.token.refrescar',
]);

test('the SII configuration and CAF list isolate owners and hide signing secrets', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('finanzas.sii.viewAny'));

    foreach ([$owner, $other] as $user) {
        ConfiguracionSii::create([
            'owner_id' => $user->id,
            'razon_social' => $user->is($owner) ? 'Empresa propia' : 'Empresa ajena',
            'certificado_password' => 'private-pfx-password',
        ]);

        CafFolio::create([
            'owner_id' => $user->id,
            'tipo_documento' => 33,
            'folio_desde' => 1,
            'folio_hasta' => 10,
            'folio_siguiente' => 1,
            'xml_caf' => '<AUTORIZACION>private-caf</AUTORIZACION>',
            'ambiente' => 'certificacion',
        ]);
    }

    $this->actingAs($owner)->get(route('sii.config.certificado'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('config.razon_social', 'Empresa propia')
            ->missing('config.certificado_password'));

    $this->get(route('sii.config.folios'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cafs', 1)
            ->where('cafs.0.owner_id', $owner->id)
            ->missing('cafs.0.xml_caf'));
});

test('an SII editor can change only their own environment', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $owner->givePermissionTo(
        Permission::findOrCreate('finanzas.sii.viewAny'),
        Permission::findOrCreate('finanzas.sii.edit'),
    );
    $otherConfig = ConfiguracionSii::create(['owner_id' => $other->id, 'ambiente' => 'certificacion']);

    $this->actingAs($owner)->post(route('sii.config.ambiente.update'), [
        'owner_id' => $other->id,
        'ambiente' => 'produccion',
    ])->assertSessionHas('success');

    expect($otherConfig->fresh()->ambiente)->toBe('certificacion');

    $this->get(route('sii.index'))
        ->assertInertia(fn (Assert $page) => $page->where('ambiente', 'produccion'));
});

test('the certificate check rejects invalid files without saving them', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(
        Permission::findOrCreate('finanzas.sii.viewAny'),
        Permission::findOrCreate('finanzas.sii.edit'),
    );

    $this->actingAs($owner)->postJson(route('sii.config.certificado.probar'), [
        'certificado' => UploadedFile::fake()->createWithContent('invalid.pfx', 'not a certificate'),
        'password' => 'invalid',
    ])->assertJsonPath('success', false);

    $this->assertDatabaseMissing('configuracion_siis', ['owner_id' => $owner->id]);
});
