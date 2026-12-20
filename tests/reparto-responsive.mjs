import assert from 'node:assert/strict';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';
import fixtures from './responsive-backend-fixtures.mjs';

const { server, origin } = await startFixtureServer();
let browser;
const issues = [];
try {
    browser = await connectBrowser(origin);
    const { send, evaluate, waitFor, escape } = browser;
    const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    const button = (label) =>
        "[...document.querySelectorAll('button')].find(b=>b.offsetWidth && b.textContent.trim().startsWith(" +
        JSON.stringify(label) +
        '))';
    async function press(label) {
        await waitFor('!!' + button(label), label);
        await evaluate(button(label) + '.click()');
        await pause(300);
    }
    for (const [width, height] of [
        [320, 568],
        [390, 844],
        [740, 360],
        [768, 1024],
        [1024, 768],
        [1440, 900],
    ]) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: false,
        });
        async function check(name, dialog = false) {
            await pause(100);
            const failures = await evaluate(`(()=>{
 const root=${dialog ? "document.querySelector('[role=dialog]')" : 'document.documentElement'};
 if(!root)return ['missing dialog'];
 const problems=[];
 if(root.scrollWidth>root.clientWidth+2)problems.push('overflow '+root.scrollWidth+'/'+root.clientWidth);
 if(root!==document.documentElement && (root.getBoundingClientRect().top<0 || root.getBoundingClientRect().bottom>innerHeight+1))problems.push('height');
 for(const el of root.querySelectorAll('button,input,select,textarea')){
 if(!el.offsetWidth||el.closest('aside,[data-sidebar], [aria-hidden=true]'))continue;
 const r=el.getBoundingClientRect();
 if(r.left< -2||r.right>innerWidth+2|| (el.tagName==='BUTTON' && el.scrollWidth>el.clientWidth+3))problems.push((el.innerText||el.placeholder||el.tagName).slice(0,28)+' '+Math.round(r.left)+'..'+Math.round(r.right));
 }
 if(root!==document.documentElement){
 const submit=root.querySelector('button[type=submit],form button:not([type])');
 if(!submit)problems.push('missing submit');
 else{
 submit.scrollIntoView({block:'center',behavior:'instant'});
 const box=submit.getBoundingClientRect();
 const bounds=root.getBoundingClientRect();
 if(box.top<bounds.top-1||box.bottom>bounds.bottom+1)problems.push('submit fuera del modal');
 }
 }
 return problems.slice(0,6);
 })()`);
            if (failures.length) issues.push({ width, name, failures });
        }
        async function visit(path) {
            await send('Page.navigate', { url: origin + path });
            await waitFor(
                'location.pathname===' +
                    JSON.stringify(path) +
                    ' && (' +
                    (fixtures.find((f) => f.path === path).ready ??
                        'document.querySelector("h1")!==null') +
                    ')',
                path,
            );
            await pause(280);
        }
        async function modal(label) {
            await press(label);
            await check(label, true);
            await escape();
            await pause(270);
        }
        await visit('/pedidos-recibidos');
        await check('pedidos');
        await visit('/pedidos-recibidos/28');
        await check('detalle');
        await press('Enviar a reparto');
        await check('privado', true);
        await evaluate(
            "const elMode=document.querySelector('[role=dialog] select');elMode.value='libre';elMode.dispatchEvent(new Event('change',{bubbles:true}))",
        );
        await waitFor("!!document.querySelector('#reparto-pago')", 'pago');
        assert.equal(
            await evaluate("document.querySelector('#reparto-pago').value"),
            '4000',
        );
        await check('pago', true);
        await escape();
        await visit('/entregas');
        await check('entregas');
        await press('Pool de repartidores');
        await check('pool');
        for (const label of [
            'Nueva oferta',
            'Reenviar con mejor precio',
            'Editar',
            'Retirar',
        ])
            await modal(label);
        await press('Tarifas de Despacho');
        await check('tarifas');
        await modal('Nueva tarifa');
        console.log(
            width,
            height,
            JSON.stringify(issues.filter((i) => i.width === width)),
        );
    }
    assert.deepEqual(issues, []);
    assert.deepEqual(browser.exceptions, []);
} catch (error) {
    console.log(
        browser.exceptions.slice(0, 2),
        await browser.evaluate('document.body.innerText.slice(0,250)'),
    );
    throw error;
} finally {
    browser?.close();
    server.closeAllConnections();
    server.close();
}
