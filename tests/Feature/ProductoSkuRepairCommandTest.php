<?php

use App\Models\Producto;
use App\Models\SkuVariante;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('diagnostica y repara códigos sucios y owner_id inconsistente sin tocar colisiones', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $empleado = User::factory()->create(['creator_id' => $ownerA->id]);

    $productoSucio = Producto::factory()->create([
        'owner_id' => $ownerB->id,
        'user_id' => $empleado->id,
        'codigo' => 'RAW-01',
    ]);
    DB::table('productos')->where('id', $productoSucio->id)->update([
        'codigo' => "RAW\u{00A0} 01",
        'codigo_normalizado' => null,
    ]);

    $productoSinOwner = Producto::factory()->create([
        'owner_id' => $ownerA->id,
        'user_id' => $ownerA->id,
        'codigo' => 'NULL-01',
    ]);
    DB::table('productos')->where('id', $productoSinOwner->id)->update([
        'owner_id' => null,
        'codigo_normalizado' => null,
    ]);

    $colisionA = Producto::factory()->create([
        'owner_id' => $ownerB->id,
        'user_id' => $ownerB->id,
        'codigo' => 'COL-A',
    ]);
    $colisionB = Producto::factory()->create([
        'owner_id' => $ownerB->id,
        'user_id' => $ownerB->id,
        'codigo' => 'COL-B',
    ]);
    DB::table('productos')->whereIn('id', [$colisionA->id, $colisionB->id])->update([
        'codigo_normalizado' => null,
    ]);
    DB::table('productos')->where('id', $colisionA->id)->update(['codigo' => 'COL-1']);
    DB::table('productos')->where('id', $colisionB->id)->update(['codigo' => 'COL-1 ']);

    $productoVariante = Producto::factory()->create([
        'owner_id' => $ownerA->id,
        'user_id' => $ownerA->id,
        'codigo' => 'CON-VARIANTE',
    ]);
    $variante = new SkuVariante;
    $variante->fill([
        'producto_id' => $productoVariante->id,
        'sku' => 'VAR-01',
    ]);
    $variante->owner_id = $ownerA->id;
    $variante->save();
    DB::table('sku_variantes')->where('id', $variante->id)->update([
        'sku' => "VAR\u{00A0} 1",
        'sku_normalizado' => null,
    ]);

    $this->artisan('productos:reparar-codigos')
        ->expectsOutputToContain('Modo diagnóstico (dry-run)')
        ->expectsOutputToContain('owner_id NULL: 1')
        ->expectsOutputToContain('Grupos con colisión normalizada por empresa: 1')
        ->assertSuccessful();

    $this->assertDatabaseHas('productos', [
        'id' => $productoSucio->id,
        'codigo' => "RAW\u{00A0} 01",
        'owner_id' => $ownerB->id,
    ]);
    $this->assertDatabaseHas('sku_variantes', [
        'id' => $variante->id,
        'sku' => "VAR\u{00A0} 1",
    ]);

    $this->artisan('productos:reparar-codigos', ['--apply' => true])
        ->expectsOutputToContain('Modo APPLY')
        ->expectsOutputToContain('Productos actualizados:')
        ->assertSuccessful();

    $this->assertDatabaseHas('productos', [
        'id' => $productoSucio->id,
        'codigo' => 'RAW01',
        'codigo_normalizado' => 'RAW01',
        'owner_id' => $ownerA->id,
    ]);
    $this->assertDatabaseHas('productos', [
        'id' => $productoSinOwner->id,
        'owner_id' => $ownerA->id,
        'codigo_normalizado' => 'NULL-01',
    ]);
    $this->assertDatabaseHas('sku_variantes', [
        'id' => $variante->id,
        'sku' => 'VAR1',
        'sku_normalizado' => 'VAR1',
    ]);
    $this->assertDatabaseHas('productos', [
        'id' => $colisionA->id,
        'codigo' => 'COL-1',
        'codigo_normalizado' => null,
    ]);
    $this->assertDatabaseHas('productos', [
        'id' => $colisionB->id,
        'codigo' => 'COL-1 ',
        'codigo_normalizado' => null,
    ]);
});
