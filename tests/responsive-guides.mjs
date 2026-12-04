import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import backendFixtures from './responsive-backend-fixtures.mjs';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const catalogPath = '/cursos/guias/comercial';
const records = JSON.parse(
    execFileSync(
        'php',
        [
            '-r',
            String.raw`
    require 'vendor/autoload.php';
    echo json_encode([
        'CRM & Ventas' => App\Support\CommercialGuides::all(),
        ...App\Support\PlatformGuides::groups(),
    ], JSON_THROW_ON_ERROR);
`,
        ],
        { encoding: 'utf8' },
    ),
);
const groups = Object.entries(records).map(([title, guides]) => ({
    title,
    guides: Object.entries(guides).map(([slug, { title, summary }]) => ({
        slug,
        title,
        summary,
    })),
}));
const component = 'LMS/Courses/CommercialGuides';
const fixtures = [
    ...backendFixtures.filter(({ path }) => path === '/inventarios'),
    ...['categorias', 'productos'].map((slug) => ({
        path: `${catalogPath}/${slug}`,
        component,
        props: {
            groups,
            guide: { ...records['CRM & Ventas'][slug], moduleUrl: `/${slug}` },
            previous: null,
            next: null,
        },
    })),
    {
        path: catalogPath,
        component,
        props: { groups, guide: null, previous: null, next: null },
    },
    ...Object.entries(records['Operaciones e Inventario']).map(
        ([slug, guide], index, entries) => {
            const adjacent = (entry) =>
                entry ? { slug: entry[0], title: entry[1].title } : null;

            return {
                path: `${catalogPath}/${slug}`,
                component,
                props: {
                    groups,
                    guide: { ...guide, moduleUrl: `/${slug}` },
                    previous: adjacent(entries[index - 1]),
                    next: adjacent(entries[index + 1]),
                },
            };
        },
    ),
];

const { server, origin } = await startFixtureServer(fixtures);
let browser;
try {
    browser = await connectBrowser(origin);
    const { send, evaluate, waitFor, click, fill } = browser;
    const assertFits = async (label) => {
        assert.ok(
            await evaluate(
                'document.documentElement.scrollWidth <= window.innerWidth + 1',
            ),
            label,
        );
    };
    const inventoryLink = `a[href="${catalogPath}/inventarios"]`;

    for (const width of [320, 400, 768, 1024, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height: 800,
            deviceScaleFactor: 1,
            mobile: width < 768,
        });
        await send('Page.navigate', { url: origin + catalogPath });
        await waitFor(
            '!!document.querySelector("#buscar-guia")',
            'catálogo de guías',
        );
        await assertFits(`Catálogo sin desbordamiento a ${width} px`);
        await click('summary');
        assert.ok(await evaluate('document.querySelector("details").open'));

        await fill('#buscar-guia', 'operaciones inventário');
        await waitFor(
            `!!document.querySelector('${inventoryLink}')?.getClientRects().length`,
            'búsqueda por área e inventario',
        );
        await assertFits(`Resultados sin desbordamiento a ${width} px`);
        await click(inventoryLink);
        await waitFor(
            'document.querySelector("h1")?.textContent === "Inventario"',
            'detalle de Inventario',
        );
        await assertFits(`Detalle sin desbordamiento a ${width} px`);
        assert.ok(
            await evaluate(
                '!!document.querySelector("#guia-ejemplo") && !!document.querySelector("#guia-practica")',
            ),
        );
        const moduleLink = 'a[href="/inventarios"][target="_blank"]';
        assert.ok(
            await evaluate(
                `document.querySelector('${moduleLink}')?.relList.contains('noopener')`,
            ),
        );
        if (width === 400) {
            await click(moduleLink);
            let opened;
            for (let attempt = 0; attempt < 30 && !opened; attempt++) {
                const { targetInfos } = await send('Target.getTargets');
                opened = targetInfos.find(
                    (target) =>
                        target.type === 'page' &&
                        target.url === origin + '/inventarios',
                );
                if (!opened) {
                    await new Promise((resolve) => setTimeout(resolve, 100));
                }
            }
            assert.ok(opened, 'Inventario abre en otra pestaña');
            assert.equal(
                await evaluate('location.pathname'),
                catalogPath + '/inventarios',
            );
            await send('Target.closeTarget', { targetId: opened.targetId });
            await send('Page.bringToFront');
        }
        await click(`a[href="${catalogPath}/movimientos"]`);
        await waitFor(
            'document.querySelector("h1")?.textContent === "Movimientos de inventario"',
            'siguiente guía',
        );
        await click(inventoryLink);
        await waitFor(
            'document.querySelector("h1")?.textContent === "Inventario"',
            'guía anterior',
        );
        await click(`a[href="${catalogPath}"]`);
        await waitFor(
            '!!document.querySelector("#buscar-guia")',
            'regreso al catálogo',
        );
        await fill('#buscar-guia', 'sin coincidencias 12345');
        await waitFor(
            'document.body.innerText.includes("No encontramos guías")',
            'estado sin resultados',
        );
        console.log(`PASS guías a ${width} px`);
    }
    for (const slug of ['categorias', 'productos']) {
        await send('Page.navigate', { url: origin + catalogPath + '/' + slug });
        await waitFor(
            `!!document.querySelector('ol a[href="/${slug}"][target="_blank"]')`,
            `enlace en los pasos de ${slug}`,
        );
    }
    assert.deepEqual(browser.exceptions, []);
} finally {
    browser?.close();
    server.closeAllConnections();
    await new Promise((resolve) => server.close(resolve));
}
