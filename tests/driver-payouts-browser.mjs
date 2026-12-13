import assert from 'node:assert/strict';
import backendFixtures from './responsive-backend-fixtures.mjs';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const payout = {
    id: 41, owner_id: 12, driver_name: 'Repartidor freelancer de prueba',
    freelancer: true, amount: 12500, status: 'pending',
    created_at: '2026-12-12T12:00:00Z', note: null,
    method: {
        type: 'bank', label: 'Cuenta de prueba',
        details: { holder: 'Titular de prueba', account_number: '123456789012345678901234567890' },
    },
    items: [{ id: 1, order_number: 'PED-20261212-LARGO', store_name: 'Tienda que publicó el pedido', origin: 'aceptado_pool', amount: 12500 }],
};
let received;
const { server, origin } = await startFixtureServer(backendFixtures, async (request, response, url) => {
    if (request.method === 'GET' && url.pathname === '/entregas/solicitudes-de-pago') {
        response.writeHead(200, { 'Content-Type': 'application/json' });
        response.end(JSON.stringify({ payouts: { data: [payout], current_page: 1, last_page: 1 }, can_resolve: true }));
        return true;
    }
    if (request.method === 'PATCH' && url.pathname === '/entregas/solicitudes-de-pago/41') {
        let body = '';
        for await (const chunk of request) body += chunk;
        received = JSON.parse(body);
        payout.status = received.status;
        payout.note = received.note;
        response.writeHead(200, { 'Content-Type': 'application/json' });
        response.end(JSON.stringify({ success: true }));
        return true;
    }
    return false;
});

let browser;
try {
    browser = await connectBrowser(origin);
    const { send, waitFor, evaluate, fill } = browser;
    const clickText = (selector, label) => evaluate(
        `[...document.querySelectorAll(${JSON.stringify(selector)})].find(node => node.textContent.trim() === ${JSON.stringify(label)}).click()`,
    );
    for (const width of [360, 768, 1366]) {
        payout.status = 'pending';
        payout.note = null;
        received = null;
        await send('Emulation.setDeviceMetricsOverride', { width, height: 740, deviceScaleFactor: 1, mobile: false });
        await send('Page.navigate', { url: 'about:blank' });
        await waitFor("location.href === 'about:blank'", 'navegación anterior cerrada');
        browser.exceptions.length = 0;
        await send('Page.navigate', { url: `${origin}/entregas` });
        await waitFor("[...document.querySelectorAll('[role=tab]')].some(node => node.textContent.trim() === 'Solicitudes de pago')", 'pestaña de solicitudes');
        await clickText('[role=tab]', 'Solicitudes de pago');
        await waitFor("[...document.querySelectorAll('button')].some(node => node.textContent.trim() === 'Marcar como pagada')", 'solicitud freelancer pendiente');
        await clickText('summary', 'Ver datos de pago y pedidos');
        assert.ok(await evaluate("document.querySelector('details[open]').textContent.includes('Tienda que publicó el pedido')"));
        assert.ok(await evaluate('document.documentElement.scrollWidth <= innerWidth'), `${width}px sin desborde`);
        await clickText('button', 'Marcar como pagada');
        await fill('textarea', 'Operación manual 123');
        await clickText('button', 'Confirmar pago manual');
        await waitFor("!document.querySelector('textarea') && document.querySelector('main').innerText.includes('Operación manual 123')", 'confirmación reflejada');
        assert.deepEqual(received, { status: 'paid', note: 'Operación manual 123' });
        assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
        console.log(`PASS solicitud, origen del pool y confirmación manual a ${width}px`);
    }
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}

