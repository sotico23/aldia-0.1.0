<?php

use App\Models\PublicProfile;
use App\Models\WebSetting;

test('el sitemap incluye páginas públicas habilitadas y tiendas activas', function () {
    config(['app.url' => 'https://redcliente.example/']);
    WebSetting::getSettings()->update([
        'web_contacto_visible' => false,
        'nav_fundacion_visible' => false,
    ]);
    WebSetting::clearCache();
    $active = PublicProfile::factory()->create(['slug' => 'tienda-visible']);
    PublicProfile::factory()->create(['slug' => 'tienda-inactiva', 'is_active' => false]);

    $response = $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $sitemap = simplexml_load_string($response->getContent());
    expect($sitemap)->toBeInstanceOf(SimpleXMLElement::class)
        ->and($sitemap->getDocNamespaces()[''])->toBe('http://www.sitemaps.org/schemas/sitemap/0.9');

    $locations = array_map(fn (SimpleXMLElement $location): string => (string) $location, $sitemap->xpath('//*[local-name()="loc"]'));
    expect($locations)->toContain(
        'https://redcliente.example/',
        'https://redcliente.example/tiendas',
        'https://redcliente.example/tienda/'.$active->slug,
    )->not->toContain(
        'https://redcliente.example/tienda/tienda-inactiva',
        'https://redcliente.example/contacto',
        'https://redcliente.example/fundacion',
        'https://redcliente.example/dashboard',
        'https://redcliente.example/cursos/guias/comercial',
    );
});

test('robots anuncia el sitemap en el dominio configurado', function () {
    config(['app.url' => 'https://redcliente.example/']);

    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText('Sitemap: https://redcliente.example/sitemap.xml');
});
