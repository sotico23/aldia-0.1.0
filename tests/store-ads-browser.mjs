import assert from 'node:assert/strict';
import fixtures from './responsive-backend-fixtures.mjs';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const stores = Array.from({ length: 8 }, (_, i) => ({
    id: i + 1,
    title: 'Tienda de prueba ' + (i + 1),
    slug: 'tienda-' + (i + 1),
    user: { ciudad: 'Santiago' },
    active: true,
    ranked: true,
}));
const directory = {
    path: '/tiendas',
    component: 'marketplace/index',
    props: {
        ads: stores.slice(0, 4),
        profiles: { data: stores.slice(4) },
        categories: ['Hogar', 'Tecnología'],
        products: {
            data: stores.map((s) => ({
                id: s.id,
                slug: s.slug,
                name: 'Producto de prueba para el hogar',
                store: s.title,
                price: 1000990,
            })),
            total: 8,
            current_page: 1,
            last_page: 1,
        },
    },
};
let days;
const { server, origin } = await startFixtureServer(
    [...fixtures, directory],
    async (req, res, url) => {
        if (!url.pathname.startsWith('/configuracion-web/anuncios'))
            return false;
        res.writeHead(200, { 'Content-Type': 'application/json' });
        if (req.method === 'PATCH') {
            const parts = [];
            for await (const part of req) parts.push(part);
            days = JSON.parse(Buffer.concat(parts)).days;
            res.end('{}');
        } else
            res.end(
                JSON.stringify({
                    stores: {
                        data: stores,
                        total: 8,
                        current_page: 1,
                        last_page: 1,
                    },
                    occupied: 0,
                }),
            );
        return true;
    },
);
let browser;
try {
    browser = await connectBrowser(origin);
    const { send, waitFor, evaluate } = browser;
    for (const width of [320, 768, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height: 820,
            deviceScaleFactor: 1,
            mobile: false,
        });
        await send('Page.navigate', { url: origin + '/tiendas' });
        await waitFor(
            "document.querySelectorAll('#catalogo a[href*=producto]').length===8",
            'productos',
        );
        assert.equal(
            await evaluate(
                'document.querySelectorAll(\'a[href^="/tienda/"]:not([href*=producto])\').length',
            ),
            8,
        );
        assert.ok(
            await evaluate('document.documentElement.scrollWidth<=innerWidth'),
        );
        await send('Page.navigate', { url: origin + '/configuracion-web' });
        const btn =
            "Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Anuncios de tiendas'))";
        await waitFor('!!' + btn, 'pestaña Master');
        await evaluate(btn + '.click()');
        await waitFor(
            "!!document.querySelector('select[aria-label^=Duración]')",
            'duración',
        );
        assert.ok(
            await evaluate('document.documentElement.scrollWidth<=innerWidth'),
        );
        days = null;
        await evaluate(
            "(()=>{const s=document.querySelector('select[aria-label^=Duración]');s.value='5';s.dispatchEvent(new Event('change',{bubbles:true}))})()",
        );
        await evaluate(
            "Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Anunciar').click()",
        );
        await waitFor(
            "document.body.innerText.includes('Anuncio actualizado')",
            'confirmación',
        );
        assert.equal(days, 5);
        console.log('PASS', width);
    }
    assert.deepEqual(browser.exceptions, []);
} finally {
    browser?.close();
    server.closeAllConnections();
    server.close();
}
