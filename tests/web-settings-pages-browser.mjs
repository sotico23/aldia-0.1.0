import assert from 'node:assert/strict';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const { server, origin, writeRequests } = await startFixtureServer();
let browser;
try {
    browser = await connectBrowser(origin);
    const { send, evaluate, waitFor } = browser;
    await send('Page.navigate', { url: `${origin}/configuracion-web` });
    const selector = ['Términos y Condiciones', 'Política de Privacidad', 'Contacto']
        .map(label => `input[placeholder="${label}"]`).join(', ');
    const fields = `document.querySelectorAll(${JSON.stringify(selector)}).length`;
    const selectSection = (label) => evaluate(`[...document.querySelectorAll('button')]
        .find(button => button.textContent.trim().endsWith(${JSON.stringify(label)})).click()`);

    await waitFor("!!document.querySelector('#config-form')", 'configuración web');
    assert.equal(await evaluate(fields), 0);
    await selectSection('Páginas');
    await waitFor(`${fields} === 3`, 'editores de Páginas');
    await selectSection('Redes Sociales');
    assert.equal(await evaluate(fields), 0);
    const whatsappInput = '#whatsapp-contact-url';
    await browser.click(whatsappInput);
    await send('Input.insertText', { text: 'https://wa.me/56912345678' });
    const testLink = 'document.querySelector("a[href^=\'https://wa.me/56912345678\']")';
    await waitFor(`!!${testLink}`, 'enlace de prueba de WhatsApp');
    assert.equal(new URL(await evaluate(`${testLink}.href`)).searchParams.get('text'), 'Mensaje de prueba de RedCliente.');
    await evaluate("[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Guardar WhatsApp').click()");
    await waitFor("document.body.innerText.includes('WhatsApp de contacto guardado.')", 'WhatsApp guardado');
    assert.deepEqual(writeRequests.at(-1), {
        method: 'PATCH', path: '/configuracion-web/whatsapp-contact',
        body: { whatsapp_contact_url: 'https://wa.me/56912345678' },
    });
    await selectSection('Hero');
    assert.equal(await evaluate(fields), 0);
    await selectSection('Páginas');
    assert.equal(await evaluate(fields), 3);
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS los tres editores aparecen solo en Páginas');
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}
