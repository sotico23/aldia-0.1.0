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
const temporary = mkdtempSync(path.join(testing, 'operaciones-modals-'));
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
                if (['TEXTAREA', 'INPUT', 'SELECT'].includes(element.tagName)) return false;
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
            const bodyHasOverflow = body ? body.scrollHeight > body.clientHeight + 1 : false;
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
                headerInside: headerAfter.top >= rect.top - 1 && headerAfter.bottom <= rect.bottom + 1,
                bodyHasOverflow,
                bodyScrollable: body ? bodyHasOverflow && body.scrollTop > 0 : false,
                bodyHorizontalOverflow: body ? body.scrollWidth - body.clientWidth : null,
                controlsAfterScroll,
            };
        })()`);

    const clickByText = (text) =>
        `[...document.querySelectorAll('button')].find((button) => button.textContent.replace(/\\s+/g, ' ').includes(${JSON.stringify(text)}))?.click()`;
    const clickByIcon = (icon) =>
        `[...document.querySelectorAll('button')].find((button) => button.querySelector('svg.lucide-${icon}'))?.click()`;

    const pages = [
        {
            path: '/proveedors',
            title: 'Proveedores',
            dialogs: [
                {
                    name: 'crear',
                    open: clickByText('Nuevo Proveedor'),
                    wait: 'Registrar Nuevo Proveedor',
                },
                {
                    name: 'editar',
                    open: clickByIcon('pencil'),
                    wait: 'Actualizar Proveedor',
                },
                {
                    name: 'ver',
                    open: clickByIcon('eye'),
                    wait: 'Editar Proveedor',
                },
            ],
        },
        {
            path: '/inventarios',
            title: 'Control General de Inventario',
            dialogs: [
                {
                    name: 'crear',
                    open: clickByText('Registrar Stock'),
                    wait: 'Alta de Registro de Inventario',
                },
                {
                    name: 'editar',
                    open: clickByIcon('pencil'),
                    wait: 'Actualizar Ficha de Stock',
                },
                {
                    name: 'ver',
                    open: clickByIcon('eye'),
                    wait: 'Detalles del Producto',
                },
            ],
        },
        {
            path: '/movimientos',
            title: 'Movimientos de Stock',
            dialogs: [
                {
                    name: 'crear',
                    open: clickByText('Registrar Ajuste'),
                    wait: 'Registrar Ajuste de Stock',
                },
                {
                    name: 'editar',
                    open: clickByIcon('pencil'),
                    wait: 'Modificar Registro Histórico',
                },
            ],
        },
        {
            path: '/lotes',
            title: 'Gestión de Lotes',
            dialogs: [
                {
                    name: 'crear',
                    open: clickByText('Registrar Lote'),
                    wait: 'Registrar Nuevo Lote',
                },
                {
                    name: 'editar',
                    open: clickByIcon('pencil'),
                    wait: 'Editar Lote de Producción',
                },
            ],
        },
        {
            path: '/compras',
            title: 'Ordenes de Compra',
            dialogs: [
                {
                    name: 'crear',
                    open: clickByText('Generar Orden'),
                    wait: 'Nueva Orden de Compra',
                    beforeInspect: `(() => {
                        const dialog = document.querySelector('[role=dialog][data-state=open]');
                        const button = [...dialog.querySelectorAll('button')]
                            .find((item) => item.textContent.includes('Agregar'));
                        for (let i = 0; i < 3; i++) button.click();
                    })()`,
                },
                {
                    name: 'editar',
                    open: clickByIcon('pencil'),
                    wait: 'Editar Orden de Compra',
                    beforeInspect: `(() => {
                        const dialog = document.querySelector('[role=dialog][data-state=open]');
                        const button = [...dialog.querySelectorAll('button')]
                            .find((item) => item.textContent.includes('Agregar'));
                        for (let i = 0; i < 2; i++) button.click();
                    })()`,
                },
            ],
        },
        {
            path: '/vacios',
            title: 'Vacíos',
            dialogs: [
                {
                    name: 'crear',
                    open: `[...document.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Nuevo')?.click()`,
                    wait: 'Nuevo Vacío',
                },
                {
                    name: 'editar',
                    open: clickByIcon('pencil'),
                    wait: 'Editar Vacío',
                },
            ],
        },
    ];

    const sizes = [
        [320, 480],
        [320, 800],
        [400, 800],
        [768, 800],
        [1024, 800],
        [1280, 800],
        [800, 360],
    ];
    const closeDialog = async () => {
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
            'cierre del modal',
        );
        await delay(100);
    };

    for (const [width, height] of sizes) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: false,
        });
        for (const page of pages) {
            browser.exceptions.length = 0;
            await send('Page.navigate', {
                url: `${fixture.origin}${page.path}`,
            });
            await waitFor(
                `location.pathname === ${JSON.stringify(page.path)} && document.querySelector('h1')?.textContent.trim() === ${JSON.stringify(page.title)}`,
                `listado ${page.path}`,
            );
            await delay(250);
            for (const dialog of page.dialogs) {
                await evaluate(dialog.open);
                await waitFor(
                    `document.querySelector('[role=dialog][data-state=open]')?.textContent.includes(${JSON.stringify(dialog.wait)})`,
                    `modal ${page.path} ${dialog.name}`,
                );
                if (dialog.beforeInspect) {
                    await evaluate(dialog.beforeInspect);
                }
                await delay(200);
                const metrics = await inspectDialog();
                const failures = [];
                const check = (condition, message) => {
                    if (!condition) failures.push(message);
                };
                check(
                    metrics.docWidth <= width + 1,
                    `desborde horizontal de pagina: ${metrics.docWidth}`,
                );
                check(
                    metrics.dialogBounds.left >= 0 &&
                        metrics.dialogBounds.right <= width + 1,
                    `dialogo fuera del ancho: ${JSON.stringify(metrics.dialogBounds)}`,
                );
                check(
                    metrics.dialogBounds.top >= 0 &&
                        metrics.dialogBounds.bottom <= height + 1,
                    `dialogo fuera del alto: ${JSON.stringify(metrics.dialogBounds)}`,
                );
                check(
                    !metrics.dialogScrollable,
                    'el contenedor del dialogo mantiene scroll propio',
                );
                check(
                    metrics.dialogHorizontalOverflow <= 1,
                    'el dialogo desborda horizontalmente',
                );
                check(
                    metrics.bodyHasOverflow ? metrics.bodyScrollable : true,
                    'el cuerpo del modal no permite desplazarse',
                );
                check(
                    metrics.scrollers.length ===
                        (metrics.bodyHasOverflow ? 1 : 0),
                    `scrolls verticales detectados: ${JSON.stringify(metrics.scrollers)}`,
                );
                if (metrics.bodyHasOverflow) {
                    check(
                        metrics.scrollers[0].className.includes(
                            'overscroll-contain',
                        ),
                        `scroll vertical fuera del cuerpo: ${JSON.stringify(metrics.scrollers)}`,
                    );
                }
                check(
                    metrics.bodyHorizontalOverflow === null ||
                        metrics.bodyHorizontalOverflow <= 1,
                    `el cuerpo desborda horizontalmente: ${metrics.bodyHorizontalOverflow}`,
                );
                check(
                    metrics.clipped.length === 0,
                    `controles recortados: ${JSON.stringify(metrics.clipped)}`,
                );
                check(
                    metrics.controlsAfterScroll === 0,
                    'controles fuera de pantalla tras desplazar',
                );
                check(
                    metrics.footerPinned && metrics.headerPinned,
                    'cabecera o pie se desplazan con el contenido',
                );
                check(
                    metrics.footerInside && metrics.headerInside,
                    'cabecera o pie queda fuera del dialogo',
                );
                check(
                    metrics.footerButtons.length > 0 &&
                        metrics.footerButtons.every(Boolean),
                    'botones del pie no son accesibles',
                );
                check(
                    browser.exceptions.length === 0,
                    `excepciones JS: ${browser.exceptions.join('\n')}`,
                );
                results.push({
                    path: page.path,
                    width,
                    height,
                    dialog: dialog.name,
                    failures,
                    metrics,
                });
                await closeDialog();
            }
        }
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
