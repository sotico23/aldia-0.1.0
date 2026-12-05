import assert from 'node:assert/strict';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const { server, origin } = await startFixtureServer();
let browser;
try {
    browser = await connectBrowser(origin);
    const { send, evaluate, waitFor } = browser;
    for (const width of [1920, 1440, 1024, 400]) {
        await send('Emulation.setDeviceMetricsOverride', {
            width, height: 800, deviceScaleFactor: 1, mobile: false,
        });
        await send('Page.navigate', { url: `${origin}/pos` });
        await waitFor('!!document.querySelector("[data-testid=pos-catalog]")', 'catálogo POS');
        await new Promise(resolve => setTimeout(resolve, 500));
        const result = await evaluate(`(() => {
            const catalog = document.querySelector('[data-testid=pos-catalog]');
            const cart = document.querySelector('[data-testid=pos-cart]');
            const footer = document.querySelector('[data-testid=pos-checkout]');
            const before = footer.getBoundingClientRect();
            catalog.scrollTop = catalog.scrollHeight;
            const after = footer.getBoundingClientRect();
            return {
                documentHeight: document.documentElement.scrollHeight,
                documentWidth: document.documentElement.scrollWidth,
                scrollable: catalog.scrollHeight > catalog.clientHeight,
                scrolled: catalog.scrollTop > 0,
                cartVisible: cart.getClientRects().length > 0,
                footerTop: after.top, footerBottom: after.bottom,
                footerMoved: before.top !== after.top,
            };
        })()`);
        assert.ok(result.documentHeight <= 801, `${width}px: página sin scroll vertical: ${JSON.stringify(result)}`);
        assert.ok(result.documentWidth <= width, `${width}px: sin desborde horizontal`);
        assert.ok(result.scrollable && result.scrolled, `${width}px: catálogo con scroll propio`);
        if (result.cartVisible) {
            assert.ok(!result.footerMoved, `${width}px: carrito independiente del catálogo`);
            assert.ok(result.footerTop >= 0 && result.footerBottom <= 800, `${width}px: totales y cobro visibles`);
        }
        assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
        console.log(`PASS POS scroll independiente ${width}px`);
    }

    const resize = (width, height) => send('Emulation.setDeviceMetricsOverride', {
        width, height, deviceScaleFactor: 1, mobile: false,
    });
    const dialog = '[data-testid=pos-delivery-dialog]';
    await browser.click('[aria-label="Abrir carrito de compras"]');
    await waitFor('document.querySelector("#include-delivery-mobile")?.getAttribute("aria-checked") === "false"', 'carrito móvil hidratado');
    await browser.click('#include-delivery-mobile');
    await waitFor(`!!document.querySelector('${dialog}[data-state=open]')`, 'despacho');
    await browser.click('#delivery-recipient-mobile');
    await send('Input.insertText', { text: 'Cliente de prueba' });
    await resize(800, 360);
    await waitFor(`(() => {
        const dialog = document.querySelector('${dialog}');
        return innerHeight === 360 && dialog.clientHeight <= 328 &&
            dialog.getAnimations().every(animation => animation.playState !== 'running');
    })()`, 'ajuste del despacho al girar');
    const landscape = await evaluate(`(() => {
        const dialog = document.querySelector('${dialog}');
        const bounds = dialog.getBoundingClientRect();
        return {
            fits: bounds.left >= 0 && bounds.right <= innerWidth &&
                bounds.top >= 0 && bounds.bottom <= innerHeight,
            scrollable: dialog.scrollHeight > dialog.clientHeight,
            recipient: document.querySelector('#delivery-recipient-mobile').value,
        };
    })()`);
    assert.deepEqual(landscape, {
        fits: true, scrollable: true, recipient: 'Cliente de prueba',
    });
    await browser.click(`${dialog} [data-slot=dialog-footer] button`);
    await waitFor(`!document.querySelector('${dialog}')`, 'cierre del despacho');
    assert.equal(await evaluate('document.querySelector("#include-delivery-mobile").getAttribute("aria-checked")'), 'true');
    assert.ok(await evaluate(`(() => {
        const cart = document.querySelector('[data-slot=sheet-content]');
        const payment = [...cart.querySelectorAll('button')]
            .find(button => button.textContent.trim() === 'Efectivo');
        payment.scrollIntoView({ block: 'center' });
        const bounds = payment.getBoundingClientRect();
        return bounds.top >= 0 && bounds.bottom <= innerHeight &&
            cart.scrollWidth <= cart.clientWidth;
    })()`), 'cobro accesible en horizontal');
    await resize(360, 800);
    await evaluate(`[...document.querySelector('[data-slot=sheet-content]').querySelectorAll('button')]
        .find(button => button.textContent.trim() === 'Editar despacho').click()`);
    await waitFor(`!!document.querySelector('${dialog}[data-state=open]')`, 'edición de despacho');
    assert.equal(await evaluate('document.querySelector("#delivery-recipient-mobile").value'), 'Cliente de prueba');
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS formulario de despacho en vertical y horizontal');

    await send('Page.navigate', { url: `${origin}/pos` });
    await waitFor('!!document.querySelector("[data-testid=pos-catalog] [data-slot=card]")', 'productos a la venta');
    await browser.click('[data-testid=pos-catalog] [data-slot=card]');
    await browser.click('[aria-label="Abrir carrito de compras"]');
    await waitFor('document.querySelector("#include-delivery-mobile")?.getAttribute("aria-checked") === "false"', 'carrito móvil hidratado');
    await browser.click('#include-delivery-mobile');
    await new Promise((resolve) => setTimeout(resolve, 200));
    await waitFor(`!!document.querySelector('[data-testid=pos-delivery-dialog][data-state=open]')`, 'despacho');
    const setField = (selector, value) => evaluate(`(()=>{const input=document.querySelector(${JSON.stringify(selector)});Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(input,${JSON.stringify(value)});input.dispatchEvent(new Event('input',{bubbles:true}))})()`);
    await setField('#delivery-recipient-mobile', 'María Destino');
    await setField('#delivery-phone-mobile', '+56 9 8765 4321');
    await setField('#delivery-commune-mobile', 'Providencia');
    await setField('#delivery-address-mobile', 'Av. Siempre Viva 742');
    await setField('#manual-distance-mobile', '3.5');
    await setField('#manual-cost-mobile', '5000');
    await browser.click('[data-testid=pos-delivery-dialog] [data-slot=dialog-footer] button');
    await waitFor(`!document.querySelector('[data-testid=pos-delivery-dialog][data-state=open]')`, 'cierre del despacho');
    await waitFor(`[...document.querySelectorAll('[data-slot=sheet-content] button')]
        .some(button => button.textContent.trim() === 'Efectivo' && !button.disabled)`, 'cobro habilitado');
    await evaluate(`[...document.querySelectorAll('[data-slot=sheet-content] button')]
        .find(button => button.textContent.trim() === 'Efectivo').click()`);
    await waitFor('!!document.querySelector("a[href^=\'https://wa.me/\']")', 'botón de WhatsApp');
    const shareUrl = new URL(await evaluate('document.querySelector("a[href^=\'https://wa.me/\']").href'));
    const texto = shareUrl.searchParams.get('text');
    assert.equal(shareUrl.origin + shareUrl.pathname, 'https://wa.me/56912345678');
    assert.match(texto, /POS-PRUEBA-42[\s\S]*Producto de prueba 1[\s\S]*14\.990/);
    assert.match(texto, /Documento: boleta[\s\S]*IVA:[\s\S]*Método de pago: efectivo/);
    assert.match(texto, /Datos del despacho:[\s\S]*Comuna o regla de kilómetros: Ingreso manual[\s\S]*Distancia: 3\.5 km[\s\S]*Monto del despacho: \$5\.000[\s\S]*Nombre del cliente \(envío\): María Destino[\s\S]*Teléfono de contacto: \+56 9 8765 4321[\s\S]*Comuna: Providencia[\s\S]*Dirección exacta de entrega: Av\. Siempre Viva 742/);
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS resumen de venta y datos de despacho para el WhatsApp configurado');

    await evaluate(`(() => {
        window.__sonido = 0;
        window.AudioContext = class {
            constructor() { this.currentTime = 0; this.destination = {}; }
            createOscillator() { return { frequency: { setValueAtTime() {} }, connect() {}, start() { window.__sonido++; }, stop() {} }; }
            createGain() { return { gain: { setValueAtTime() {}, exponentialRampToValueAtTime() {} }, connect() {} }; }
            resume() { return Promise.resolve(); }
        };
        window.__vibraciones = [];
        Object.defineProperty(navigator, 'vibrate', { configurable: true, value: (patron) => { window.__vibraciones.push(patron); return true; } });
        window.dispatchEvent(new CustomEvent('app:notification-created', { detail: { title: 'Notificación de prueba', message: 'Venta registrada', link: '/mis-ventas/1' } }));
    })()`);
    await waitFor("document.body.innerText.includes('Notificación de prueba')", 'toast de notificación');
    const feedback = await evaluate('({ sonido: window.__sonido, vibraciones: window.__vibraciones })');
    assert.ok(feedback.sonido >= 2, `sonido: ${JSON.stringify(feedback)}`);
    assert.deepEqual(feedback.vibraciones, [[120, 60, 120]]);
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS aviso sonoro y vibración para nuevas notificaciones');
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}
