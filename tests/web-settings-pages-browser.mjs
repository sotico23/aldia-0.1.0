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
        if (pagesForm.has(field)) settings[attribute] = pagesForm.get(field) === '1';
    }
    for (const [key, value] of pagesForm) {
        const match = key.match(/^apk\[(east|repartidor)\]\[(photo_[1-5])_file\]$/);
        if (match && typeof value !== 'string') {
            settings[`apk_${match[1]}_${match[2]}`] = '/fixture-image.svg';
        }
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
    await evaluate("document.querySelectorAll('#config-form [role=switch]')[1].click()");
    await evaluate("document.querySelector('button[name=page][value=quienes_somos]').click()");
    await waitFor("document.body.innerText.includes('Página guardada.')", 'guardado de una sola página');
    assert.equal(pagesForm.get('nav[quienes_somos_visible]'), '1');
    assert.equal(pagesForm.has('nav[feedback_visible]'), false);
    assert.equal(pagesForm.has('apk[download_visible]'), false);

    assert.equal(await evaluate("document.querySelectorAll('#config-form input[type=file][multiple]').length"), 2);
    await evaluate(`(() => {
        const input = document.querySelector('#apk-photos-east');
        const files = new DataTransfer();
        files.items.add(new File(['test 1'], 'primera.png', { type: 'image/png' }));
        files.items.add(new File(['test 2'], 'segunda.png', { type: 'image/png' }));
        input.files = files.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    })()`);
    await waitFor("document.body.innerText.includes('segunda.png')", 'dos fotos seleccionadas en el mismo campo');
    await evaluate("document.querySelector('button[name=page][value=apk]').click()");
    await waitFor("!!document.querySelector('img[alt=\"Foto guardada 2\"]')", 'fotos devueltas como guardadas');
    assert.equal(pagesForm.has('nav[quienes_somos_visible]'), false);
    assert.equal(pagesForm.get('apk[east][photo_1]'), '');
    assert.equal(pagesForm.get('apk[east][photo_1_file]').name, 'primera.png');
    assert.equal(pagesForm.get('apk[east][photo_2_file]').name, 'segunda.png');
    assert.equal(browser.exceptions.length, 0, browser.exceptions.join('\n'));
    console.log('PASS Páginas envía su propio formulario y mantiene la visibilidad al recargar');
} finally {
    browser?.close();
    await new Promise(resolve => server.close(resolve));
}
