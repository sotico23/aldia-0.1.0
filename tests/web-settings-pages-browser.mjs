import assert from 'node:assert/strict';
import backendFixtures from './responsive-backend-fixtures.mjs';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const settings = backendFixtures.find(({path}) => path === '/configuracion-web').props.settings;
const visibility = {
    'nav[quienes_somos_visible]': 'nav_quienes_somos_visible',
    'nav[feedback_visible]': 'nav_feedback_visible',
    'nav[fundacion_visible]': 'nav_fundacion_visible',
    'nav[terminos_visible]': 'web_terminos_visible',
    'nav[privacidad_visible]': 'web_privacidad_visible',
    'nav[contacto_visible]': 'web_contacto_visible',
    'apk[download_visible]': 'apk_download_visible',
};
let pagesForm;
const { server, origin, writeRequests } = await startFixtureServer(backendFixtures, async (request, response, url) => {
    if (url.pathname !== '/configuracion-web/paginas' || request.method !== 'POST') return false;
    const chunks = [];
    for await (const chunk of request) chunks.push(chunk);
    pagesForm = await new Response(Buffer.concat(chunks), {
        headers: { 'Content-Type': request.headers['content-type'] },
    }).formData();
    for (const [field, attribute] of Object.entries(visibility)) {
        settings[attribute] = pagesForm.get(field) === '1';
    }
    response.writeHead(303, { Location: '/configuracion-web' }).end();
    return true;
});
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
    for (let index = 1; index < 8; index++) {
        const button = `document.querySelectorAll('#config-form [role=switch]')[${index}]`;
        await evaluate(`${button}.click()`);
        await waitFor(`${button}.getAttribute('aria-checked') === '${index === 7 ? 'true' : 'false'}'`, 'interruptor actualizado');
    }
    await evaluate("document.querySelector('#config-form').requestSubmit()");
    await waitFor("document.body.innerText.includes('Páginas guardadas.')", 'guardado independiente de Páginas');
    assert.ok(pagesForm);
    assert.equal(pagesForm.has('app_name'), false);
    assert.equal(pagesForm.has('_method'), false);
    for (const field of Object.keys(visibility).slice(0, 6)) assert.equal(pagesForm.get(field), '0');
    assert.equal(pagesForm.get('apk[download_visible]'), '1');
    await send('Page.reload', { ignoreCache: true });
    await waitFor("!!document.querySelector('#config-form') && document.querySelector('#app')?.getAttribute('data-page')?.includes('apk_download_visible')", 'recarga de valores guardados');
    await selectSection('Páginas');
    await waitFor(`${fields} === 3`, 'Páginas recargadas');
    assert.deepEqual(await evaluate("[...document.querySelectorAll('#config-form [role=switch]')].slice(1, 8).map(button => button.getAttribute('aria-checked'))"), ['false', 'false', 'false', 'false', 'false', 'false', 'true']);
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS Páginas envía su propio formulario y mantiene la visibilidad al recargar');
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}
