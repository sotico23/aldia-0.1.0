import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
import backendFixtures from './responsive-backend-fixtures.mjs';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const template = {
    path: '/quienes-somos',
    component: 'Frontend/QuienesSomos',
    props: {
        title: 'Quiénes Somos',
        subtitle: 'Conoce RedCliente',
        content: '<p>Información de RedCliente.</p>',
        web_settings: { app_name: 'RedCliente', app_logo: null },
        nav: { apk_visible: true },
    },
};
const content = JSON.parse(execFileSync('php', ['-r', "echo json_encode(require 'config/public-pages.php');"], { encoding: 'utf8' }));
const pages = Object.entries(content).map(([key, html]) => ({
    path: '/' + key.replaceAll('_', '-'),
    component: 'Frontend/' + key.split('_').map(word => word[0].toUpperCase() + word.slice(1)).join(''),
    props: { ...template.props, title: key, content: html },
}));
const publicPage = pages.find(page => page.path === '/quienes-somos');
const { server, origin } = await startFixtureServer([...backendFixtures, ...pages]);
let browser;
try {
    browser = await connectBrowser(origin);
    const { send, click, evaluate, waitFor } = browser;
    for (const width of [390, 1366]) {
        await send('Page.navigate', { url: 'about:blank' });
        await waitFor("location.href === 'about:blank'", 'navegación limpia');
        browser.exceptions.length = 0;
        publicPage.props.nav = { apk_visible: width === 390, contacto_visible: width === 390 };
        await send('Emulation.setDeviceMetricsOverride', { width, height: 800, deviceScaleFactor: 1, mobile: false });
        await send('Page.navigate', { url: `${origin}/quienes-somos` });
        await waitFor("!!document.querySelector('nav[aria-label=\"Navegación principal\"]')", 'encabezado público');
        const selector = width === 390 ? 'nav[aria-label="Navegación móvil"]' : 'nav[aria-label="Navegación principal"]';
        if (width === 390) await click('button[aria-label="Abrir menú de navegación"]');
        const links = await evaluate(`[...document.querySelectorAll(${JSON.stringify(selector + ' a')})].filter(a => a.getClientRects().length).map(a => new URL(a.href).pathname)`);
        for (const path of ['/quienes-somos', '/feedback', '/fundacion', '/terminos', '/privacidad']) {
            assert.ok(links.includes(path), `${path} debe aparecer a ${width}px`);
        }
        assert.equal(links.includes('/contacto'), width === 390);
        assert.equal(links.includes('/descarga-apk'), width === 390);
        assert.ok(await evaluate('document.documentElement.scrollWidth <= innerWidth'));
        assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
        for (const page of pages) {
            await send('Page.navigate', { url: origin + page.path });
            const heading = page.props.content.match(/<h2>(.*?)<\/h2>/)[1];
            await waitFor('document.body.innerText.includes(' + JSON.stringify(heading) + ')', page.path);
            assert.ok(await evaluate('document.documentElement.scrollWidth <= innerWidth'), page.path);
            assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
        }
        console.log(`PASS enlaces visibles y menú público a ${width}px`);
    }
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}

