<?php

namespace App\Http\Controllers;

use App\Models\PublicProfile;
use App\Models\WebSetting;
use App\Scopes\OwnerScope;
use Illuminate\Http\Response;
use XMLWriter;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $settings = WebSetting::getSettings();
        $pages = [
            'home' => true,
            'quienes-somos' => $settings->nav_quienes_somos_visible ?? true,
            'feedback' => $settings->nav_feedback_visible ?? true,
            'fundacion' => $settings->nav_fundacion_visible ?? true,
            'terminos' => $settings->web_terminos_visible ?? true,
            'privacidad' => $settings->web_privacidad_visible ?? true,
            'contacto' => $settings->web_contacto_visible ?? true,
            'marketplace.index' => true,
            'status' => true,
        ];

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach (array_keys(array_filter($pages)) as $page) {
            $this->writeUrl($xml, $this->canonicalUrl($page));
        }

        $stores = PublicProfile::withoutGlobalScope(OwnerScope::class)
            ->where('is_active', true)
            ->select('id', 'slug')
            ->lazyById();

        foreach ($stores as $store) {
            $this->writeUrl($xml, $this->canonicalUrl('marketplace.show', ['slug' => $store->slug]));
        }

        $xml->endDocument();

        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        return response("User-agent: *\nDisallow:\nSitemap: ".$this->canonicalUrl('sitemap')."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /** @param array<string, string> $parameters */
    private function canonicalUrl(string $name, array $parameters = []): string
    {
        return rtrim(config('app.url'), '/').route($name, $parameters, absolute: false);
    }

    private function writeUrl(XMLWriter $xml, string $url): void
    {
        $xml->startElement('url');
        $xml->writeElement('loc', $url);
        $xml->endElement();
    }
}
