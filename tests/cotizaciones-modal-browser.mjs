import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import {
    existsSync,
    mkdirSync,
    mkdtempSync,
    readFileSync,
    rmSync,
} from 'node:fs';
import path from 'node:path';
import { connectBrowser, startFixtureServer } from './responsive-browser.mjs';

const root = process.cwd();
const testing = path.join(root, 'storage/framework/testing');
mkdirSync(testing, { recursive: true });
const temporary = mkdtempSync(path.join(testing, 'cotizaciones-modal-'));
const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const chrome = spawn(
    process.env.CHROME_BINARY,
    [
        '--headless=new',
        '--no-sandbox',
        '--disable-gpu',
        '--no-first-run',
        '--no-default-browser-check',
        '--remote-debugging-port=0',
        `--user-data-dir=${path.join(temporary, 'profile')}`,
        'about:blank',
    ],
    { stdio: 'ignore', windowsHide: true },
);
let browser;
let server;
const results = [];
try {
    const portFile = path.join(temporary, 'profile/DevToolsActivePort');
    for (let i = 0; !existsSync(portFile); i++) {
        if (i > 200) throw new Error('Chrome did not start');
        await delay(50);
    }
    const port = readFileSync(portFile, 'utf8').split('\n')[0].trim();
    process.env.RESPONSIVE_CDP_URL = `http://127.0.0.1:${port}/json/list`;
    const fixture = await startFixtureServer();
    server = fixture.server;
    browser = await connectBrowser(fixture.origin);
    const { send, evaluate, waitFor } = browser;

    const inspectDialog = async () =>
        evaluate(`(() => {
            const dialog = document.querySelector('[role=dialog][data-state=open]');
            const rect = dialog.getBoundingClientRect();
            const scrollers = [...dialog.querySelectorAll('*')].filter((element) => {
                const styles = getComputedStyle(element);
                return ['auto', 'scroll'].includes(styles.overflowY) &&
                    element.scrollHeight > element.clientHeight + 1;
            }).map((element) => ({
                tag: element.tagName,
                className: String(element.className),
                scrollHeight: element.scrollHeight,
                clientHeight: element.clientHeight,
            }));
            const body = dialog.querySelector('.overscroll-contain');
            const header = dialog.querySelector('[data-slot=dialog-header]');
            const footer = dialog.querySelector('[data-slot=dialog-footer]');
            const controls = [...dialog.querySelectorAll('button,input,textarea,[role=combobox]')]
                .filter((element) => element.getClientRects().length &&
                    element.getBoundingClientRect().width > 0);
            const clipped = controls.filter((element) => {
                const bounds = element.getBoundingClientRect();
                let ancestor = element.parentElement;
                while (ancestor && ancestor !== dialog) {
                    const styles = getComputedStyle(ancestor);
                    if (['auto', 'scroll'].includes(styles.overflowX)) return false;
                    if (['hidden', 'clip'].includes(styles.overflowX)) {
                        const parent = ancestor.getBoundingClientRect();
                        if (bounds.left < parent.left - 2 || bounds.right > parent.right + 2) {
                            return true;
                        }
                    }
                    ancestor = ancestor.parentElement;
                }
                return bounds.left < -1 || bounds.right > innerWidth + 1;
            }).map((element) => (element.textContent || element.getAttribute('placeholder') || element.tagName).trim().slice(0, 50));
            const footerBefore = footer.getBoundingClientRect();
            const headerBefore = header.getBoundingClientRect();
            const footerButtons = [...footer.querySelectorAll('button')]
                .filter((button) => button.getClientRects().length)
                .map((button) => {
                    const bounds = button.getBoundingClientRect();
                    return bounds.width >= 44 && bounds.left >= rect.left - 1 && bounds.right <= rect.right + 1 &&
                        bounds.top >= -1 && bounds.bottom <= innerHeight + 1;
                });
            if (body) {
                body.scrollTop = body.scrollHeight;
            }
            const footerAfter = footer.getBoundingClientRect();
            const headerAfter = header.getBoundingClientRect();
            const controlsAfterScroll = controls.filter((element) => {
                const bounds = element.getBoundingClientRect();
                return bounds.left < -1 || bounds.right > innerWidth + 1;
            }).length;
            return {
                viewport: [innerWidth, innerHeight],
                docWidth: document.documentElement.scrollWidth,
                dialogBounds: {
                    left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom,
                    width: rect.width, height: rect.height,
                },
                dialogScrollable: ['auto', 'scroll'].includes(getComputedStyle(dialog).overflowY) &&
                    dialog.scrollHeight > dialog.clientHeight + 1,
                dialogHorizontalOverflow: dialog.scrollWidth - dialog.clientWidth,
                scrollers,
                clipped,
                footerButtons,
                footerPinned: Math.abs(footerBefore.top - footerAfter.top) < 1,
                headerPinned: Math.abs(headerBefore.top - headerAfter.top) < 1,
                footerInside: footerAfter.left >= rect.left - 1 && footerAfter.right <= rect.right + 1 &&
                    footerAfter.bottom <= rect.bottom + 1 && footerAfter.top >= rect.top - 1,
                footerRect: {
                    left: footerAfter.left, right: footerAfter.right,
                    top: footerAfter.top, bottom: footerAfter.bottom,
                },
                headerInside: headerAfter.top >= rect.top - 1 && headerAfter.bottom <= rect.bottom + 1,
                bodyScrollable: body ? body.scrollHeight > body.clientHeight && body.scrollTop > 0 : false,
                bodyHorizontalOverflow: body ? body.scrollWidth - body.clientWidth : null,
                controlsAfterScroll,
            };
        })()`);

    const sizes = [
        [320, 800],
        [400, 800],
        [768, 800],
        [1024, 800],
        [1280, 800],
        [1280, 720],
        [800, 360],
    ];
    for (const [width, height] of sizes) {
        browser.exceptions.length = 0;
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: false,
        });
        await send('Page.navigate', { url: `${fixture.origin}/cotizaciones` });
        await waitFor(
            `location.pathname === '/cotizaciones' && document.querySelector('h1')?.textContent.trim() === 'Cotizaciones'`,
            'listado de cotizaciones',
        );
        await delay(250);
        await evaluate(`[...document.querySelectorAll('button')]
            .find((button) => button.textContent.includes('Nueva Cotización'))?.click()`);
        await waitFor(
            `!!document.querySelector('[role=dialog][data-state=open]')`,
            'modal nueva cotización',
        );
        await evaluate(`(() => {
            const dialog = document.querySelector('[role=dialog][data-state=open]');
            const button = [...dialog.querySelectorAll('button')]
                .find((item) => item.textContent.includes('Agregar Item'));
            button.click();
            button.click();
        })()`);
        await delay(200);
        const create = await inspectDialog();
        const createFailures = [];
        const check = (condition, message) => {
            if (!condition) createFailures.push(message);
        };
        check(
            create.docWidth <= width + 1,
            `desborde horizontal de pagina: ${create.docWidth}`,
        );
        check(
            create.dialogBounds.left >= 0 &&
                create.dialogBounds.right <= width + 1,
            `dialogo fuera del ancho: ${JSON.stringify(create.dialogBounds)}`,
        );
        check(
            create.dialogBounds.top >= 0 &&
                create.dialogBounds.bottom <= height + 1,
            `dialogo fuera del alto: ${JSON.stringify(create.dialogBounds)}`,
        );
        check(
            !create.dialogScrollable,
            'el contenedor del dialogo mantiene scroll propio',
        );
        check(
            create.dialogHorizontalOverflow <= 1,
            'el dialogo desborda horizontalmente',
        );
        check(
            create.scrollers.length === 1,
            `scrolls verticales detectados: ${JSON.stringify(create.scrollers)}`,
        );
        check(
            create.bodyScrollable,
            'el cuerpo del formulario no permite desplazarse',
        );
        check(
            create.bodyHorizontalOverflow <= 1,
            `el cuerpo desborda horizontalmente: ${create.bodyHorizontalOverflow}`,
        );
        check(
            create.clipped.length === 0,
            `controles recortados: ${JSON.stringify(create.clipped)}`,
        );
        check(
            create.controlsAfterScroll === 0,
            'controles fuera de pantalla tras desplazar',
        );
        check(
            create.footerPinned && create.headerPinned,
            'cabecera o pie se desplazan con el contenido',
        );
        check(
            create.footerInside && create.headerInside,
            'cabecera o pie queda fuera del dialogo',
        );
        check(
            create.footerButtons.length > 0 &&
                create.footerButtons.every(Boolean),
            'botones del pie no son accesibles',
        );
        check(
            browser.exceptions.length === 0,
            `excepciones JS: ${browser.exceptions.join('\n')}`,
        );
        results.push({
            width,
            height,
            dialog: 'create',
            failures: createFailures,
            metrics: create,
        });

        await send('Input.dispatchKeyEvent', {
            type: 'keyDown',
            key: 'Escape',
            code: 'Escape',
            windowsVirtualKeyCode: 27,
        });
        await send('Input.dispatchKeyEvent', {
            type: 'keyUp',
            key: 'Escape',
            code: 'Escape',
            windowsVirtualKeyCode: 27,
        });
        await waitFor(
            `!document.querySelector('[role=dialog][data-state=open]')`,
            'cierre modal nueva cotización',
        );
        await delay(150);

        await evaluate(`[...document.querySelectorAll('button')]
            .find((button) => button.querySelector('svg.lucide-eye'))?.click()`);
        await waitFor(
            `document.querySelector('[role=dialog][data-state=open]')?.textContent.includes('Resumen de Cotización')`,
            'modal de detalle',
        );
        await delay(150);
        const view = await inspectDialog();
        const viewFailures = [];
        const checkView = (condition, message) => {
            if (!condition) viewFailures.push(message);
        };
        checkView(
            view.docWidth <= width + 1,
            `desborde horizontal de pagina: ${view.docWidth}`,
        );
        checkView(
            view.dialogBounds.left >= 0 && view.dialogBounds.right <= width + 1,
            `dialogo fuera del ancho: ${JSON.stringify(view.dialogBounds)}`,
        );
        checkView(
            view.dialogBounds.top >= 0 &&
                view.dialogBounds.bottom <= height + 1,
            `dialogo fuera del alto: ${JSON.stringify(view.dialogBounds)}`,
        );
        checkView(
            !view.dialogScrollable,
            'el contenedor del dialogo mantiene scroll propio',
        );
        checkView(
            view.dialogHorizontalOverflow <= 1,
            'el dialogo desborda horizontalmente',
        );
        checkView(
            view.scrollers.length === 1,
            `scrolls verticales detectados: ${JSON.stringify(view.scrollers)}`,
        );
        checkView(
            view.bodyScrollable,
            'el contenido del detalle no permite desplazarse',
        );
        checkView(
            view.bodyHorizontalOverflow <= 1,
            `el contenido del detalle desborda: ${view.bodyHorizontalOverflow}`,
        );
        checkView(
            view.clipped.length === 0,
            `controles recortados: ${JSON.stringify(view.clipped)}`,
        );
        checkView(
            view.footerPinned && view.headerPinned,
            'cabecera o pie se desplazan con el contenido',
        );
        checkView(
            view.footerInside && view.headerInside,
            'cabecera o pie queda fuera del dialogo',
        );
        checkView(
            view.footerButtons.length > 0 && view.footerButtons.every(Boolean),
            'botones del pie no son accesibles',
        );
        checkView(
            browser.exceptions.length === 0,
            `excepciones JS: ${browser.exceptions.join('\n')}`,
        );
        results.push({
            width,
            height,
            dialog: 'view',
            failures: viewFailures,
            metrics: view,
        });
    }
    process.stdout.write(JSON.stringify(results));
} finally {
    browser?.close();
    server?.close();
    chrome.kill();
    await new Promise((resolve) => {
        if (chrome.exitCode !== null) resolve();
        else {
            chrome.once('exit', resolve);
            setTimeout(resolve, 3000);
        }
    });
    if (!path.resolve(temporary).startsWith(path.resolve(testing) + path.sep)) {
        throw new Error('Unexpected fixture directory');
    }
    for (let attempt = 0; attempt < 10; attempt++) {
        try {
            rmSync(temporary, { recursive: true, force: true });
            break;
        } catch {
            await delay(200);
        }
    }
}
