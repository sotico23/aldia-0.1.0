import assert from 'node:assert/strict';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const { server, origin } = await startFixtureServer();
let browser;
try {
    browser = await connectBrowser(origin);
    const { send, evaluate, waitFor } = browser;
    const resize = (width, height) => send('Emulation.setDeviceMetricsOverride', {
        width, height, deviceScaleFactor: 1, mobile: false,
    });
    await resize(320, 680);
    await send('Page.navigate', { url: `${origin}/usuarios-roles` });
    await waitFor("!!document.querySelector('[role=tab]')", 'pestañas de gestión');
    await browser.click('[role=tab][id$="-trigger-tiendas"]');
    await waitFor("!!document.querySelector('[role=tabpanel][data-state=active] [data-slot=card]')", 'tarjeta de tienda');
    assert.ok(await evaluate(`(() => {
        const card = document.querySelector('[role=tabpanel][data-state=active] [data-slot=card]');
        const bounds = card.getBoundingClientRect();
        return bounds.left >= 0 && bounds.right <= innerWidth && card.scrollWidth <= card.clientWidth;
    })()`));

    await evaluate("[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Verificar tienda').click()");
    await waitFor("!!document.querySelector('#store-verification-method')", 'selector de verificación');
    for (const [width, height] of [[320, 680], [760, 320], [1280, 800]]) {
        await resize(width, height);
        await waitFor(`innerWidth === ${width} && innerHeight === ${height}`, 'ajuste de ventana');
        assert.ok(await evaluate(`(() => {
            const dialog = document.querySelector('[role=dialog]');
            const bounds = dialog.getBoundingClientRect();
            const button = dialog.querySelector('button[type=submit]');
            button.scrollIntoView({ block: 'nearest' });
            return bounds.left >= 0 && bounds.right <= innerWidth &&
                bounds.top >= 0 && bounds.bottom <= innerHeight &&
                dialog.scrollWidth <= dialog.clientWidth &&
                button.getBoundingClientRect().bottom <= bounds.bottom;
        })()`), `Verificación accesible en ${width} × ${height}`);
    }
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS tiendas y modal de verificación en móvil, horizontal y escritorio');
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}
