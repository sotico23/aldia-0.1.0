<?php

use App\Models\CafFolio;
use App\Models\ConfiguracionSii;
use App\Models\User;
use App\Services\Sii\CafManager;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 6));
    $this->owner = User::factory()->create();
    $this->owner->givePermissionTo(
        Permission::findOrCreate('finanzas.sii.viewAny'),
        Permission::findOrCreate('finanzas.sii.create'),
    );
    $this->configuracion = ConfiguracionSii::create([
        'owner_id' => $this->owner->id,
        'rut' => '12.345.678-5',
        'ambiente' => 'certificacion',
    ]);
    $this->actingAs($this->owner);
});

function siiCafXml(int $desde = 10, int $hasta = 12, string $rut = '12345678-5', string $fecha = '2026-10-31'): string
{
    return "<AUTORIZACION><CAF><DA><RE>{$rut}</RE><TD>33</TD><RNG><D>{$desde}</D><H>{$hasta}</H></RNG><FA>{$fecha}</FA></DA></CAF></AUTORIZACION>";
}

function siiCafArchivo(string $xml): array
{
    return ['archivo_caf' => UploadedFile::fake()->createWithContent('caf.xml', $xml)];
}

test('SII CAF import and stock use the company environment', function () {
    config(['sii.ambiente' => 'produccion']);

    $this->post(route('sii.caf.store'), siiCafArchivo(siiCafXml()))
        ->assertRedirect(route('sii.index'))
        ->assertSessionHasNoErrors();
    $caf = CafFolio::where('owner_id', $this->owner->id)
        ->where('ambiente', 'certificacion')
        ->sole();
    expect($caf->fecha_vencimiento->toDateString())->toBe('2027-04-30');

    $this->configuracion->update(['ambiente' => 'produccion']);
    $this->post(route('sii.caf.store'), siiCafArchivo(siiCafXml()))
        ->assertRedirect(route('sii.index'))
        ->assertSessionHasNoErrors();

    $this->get(route('sii.config.folios'))->assertInertia(fn (Assert $page) => $page
        ->has('cafs', 1)
        ->where('cafs.0.ambiente', 'produccion')
        ->missing('cafs.0.xml_caf'));
});

test('SII rejects overlapping, mismatched, expired and malformed CAF files', function () {
    $this->post(route('sii.caf.store'), siiCafArchivo(siiCafXml()))->assertSessionHasNoErrors();

    foreach ([siiCafXml(12, 14), siiCafXml(rut: '11111111-1'), siiCafXml(fecha: '2026-01-01'), siiCafXml(fecha: '2026-11-31'), siiCafXml(14, 12), '<AUTORIZACION>'] as $xml) {
        $this->from(route('sii.caf.create'))
            ->post(route('sii.caf.store'), siiCafArchivo($xml))
            ->assertRedirect(route('sii.caf.create'))
            ->assertSessionHasErrors('archivo_caf');
    }

    $this->assertDatabaseCount(CafFolio::class, 1);
});

test('SII reserves only folios from the selected environment and stops when exhausted', function () {
    $manager = app(CafManager::class);
    $certificacion = $manager->importar(siiCafXml(10, 11), $this->owner->id);
    $this->configuracion->update(['ambiente' => 'produccion']);
    $produccion = $manager->importar(siiCafXml(20, 20), $this->owner->id);

    $reserva = $manager->obtenerSiguienteFolio(33, $this->owner->id, 'produccion');
    expect($reserva['folio'])->toBe(20)
        ->and($reserva['caf']->is($produccion))->toBeTrue()
        ->and($produccion->fresh()->agotado)->toBeTrue()
        ->and($certificacion->fresh()->folio_siguiente)->toBe(10);

    expect(fn () => $manager->obtenerSiguienteFolio(33, $this->owner->id, 'produccion'))
        ->toThrow(RuntimeException::class);

    expect($manager->obtenerSiguienteFolio(33, $this->owner->id, 'certificacion')['folio'])->toBe(10)
        ->and($manager->obtenerSiguienteFolio(33, $this->owner->id, 'certificacion')['folio'])->toBe(11);
});
