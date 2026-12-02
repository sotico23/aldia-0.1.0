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
    await waitFor('!!document.querySelector("#include-delivery-mobile")', 'carrito móvil');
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
    await waitFor(`[...document.querySelectorAll('[data-slot=sheet-content] button')]
        .some(button => button.textContent.trim() === 'Efectivo' && !button.disabled)`, 'cobro habilitado');
    await evaluate(`[...document.querySelectorAll('[data-slot=sheet-content] button')]
        .find(button => button.textContent.trim() === 'Efectivo').click()`);
    await waitFor('!!document.querySelector("a[href^=\'https://wa.me/\']")', 'botón de WhatsApp');
    const shareUrl = new URL(await evaluate('document.querySelector("a[href^=\'https://wa.me/\']").href'));
    assert.equal(shareUrl.origin + shareUrl.pathname, 'https://wa.me/56912345678');
    assert.match(shareUrl.searchParams.get('text'), /POS-PRUEBA-42[\s\S]*Producto de prueba 1[\s\S]*14\.990/);
    assert.match(shareUrl.searchParams.get('text'), /Documento: boleta[\s\S]*IVA:[\s\S]*Método de pago: efectivo/);
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS resumen de venta para el WhatsApp configurado');
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}
