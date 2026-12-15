const DEFAULT_PRINTER_NAME = 'CY-BX58D-9B09';
const CHUNK_SIZE = 20;
const CHUNK_DELAY_MS = 30;

const SERVICE_UUIDS = [
    '0000ff00-0000-1000-8000-00805f9b34fb',
    '0000ffe0-0000-1000-8000-00805f9b34fb',
    '0000fff0-0000-1000-8000-00805f9b34fb',
    '000018f0-0000-1000-8000-00805f9b34fb',
    '49535343-fe7d-4ae5-8fa9-9fafd205e455',
];

interface EscPosTicketResponse {
    payload: string;
    plain_text?: string;
    fallback_url?: string;
    printer_name?: string;
    columns?: number;
    paper_width_mm?: number;
}

interface BluetoothCharacteristicLike {
    properties?: {
        write?: boolean;
        writeWithoutResponse?: boolean;
    };
    writeValue?: (value: BufferSource) => Promise<void>;
    writeValueWithResponse?: (value: BufferSource) => Promise<void>;
    writeValueWithoutResponse?: (value: BufferSource) => Promise<void>;
}

interface BluetoothServiceLike {
    getCharacteristics: () => Promise<BluetoothCharacteristicLike[]>;
}

interface BluetoothServerLike {
    connected: boolean;
    connect: () => Promise<BluetoothServerLike>;
    disconnect: () => void;
    getPrimaryServices: () => Promise<BluetoothServiceLike[]>;
}

interface BluetoothDeviceLike {
    name?: string;
    gatt?: BluetoothServerLike;
}

interface BluetoothNavigatorLike {
    getAvailability?: () => Promise<boolean>;
    requestDevice: (options: {
        filters: Array<{ name?: string; namePrefix?: string }>;
        optionalServices?: string[];
    }) => Promise<BluetoothDeviceLike>;
}

declare global {
    interface Window {
        __ticketTermicoInit?: boolean;
    }
}

function sleep(ms: number): Promise<void> {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

function withAutoprint(url: string): string {
    try {
        const parsed = new URL(url, window.location.origin);
        parsed.searchParams.set('autoprint', '1');

        return parsed.toString();
    } catch {
        const separator = url.includes('?') ? '&' : '?';

        return url.includes('autoprint=')
            ? url
            : `${url}${separator}autoprint=1`;
    }
}

function base64ToBytes(base64: string): Uint8Array {
    const binary = window.atob(base64);
    const bytes = new Uint8Array(binary.length);

    for (let index = 0; index < binary.length; index += 1) {
        bytes[index] = binary.charCodeAt(index);
    }

    return bytes;
}

async function fetchTicketPayload(url: string): Promise<EscPosTicketResponse> {
    const response = await fetch(url, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) {
        throw new Error(`No se pudo obtener el ticket ESC/POS (${response.status})`);
    }

    const payload = (await response.json()) as EscPosTicketResponse;

    if (typeof payload.payload !== 'string' || payload.payload.length === 0) {
        throw new Error('El servidor no devolvió un payload ESC/POS válido.');
    }

    return payload;
}

async function findWritableCharacteristic(
    server: BluetoothServerLike,
): Promise<{
    characteristic: BluetoothCharacteristicLike;
    mode: 'withoutResponse' | 'withResponse' | 'default';
} | null> {
    const services = await server.getPrimaryServices();
    let fallback: {
        characteristic: BluetoothCharacteristicLike;
        mode: 'withResponse' | 'default';
    } | null = null;

    for (const service of services) {
        const characteristics = await service.getCharacteristics();

        for (const characteristic of characteristics) {
            const properties = characteristic.properties ?? {};

            if (
                properties.writeWithoutResponse &&
                typeof characteristic.writeValueWithoutResponse === 'function'
            ) {
                return { characteristic, mode: 'withoutResponse' };
            }

            if (
                !fallback &&
                (properties.write ||
                    typeof characteristic.writeValueWithResponse === 'function' ||
                    typeof characteristic.writeValue === 'function')
            ) {
                fallback = {
                    characteristic,
                    mode:
                        typeof characteristic.writeValueWithResponse === 'function'
                            ? 'withResponse'
                            : 'default',
                };
            }
        }
    }

    return fallback;
}

async function writePayloadToCharacteristic(
    characteristic: BluetoothCharacteristicLike,
    mode: 'withoutResponse' | 'withResponse' | 'default',
    payloadBase64: string,
): Promise<void> {
    const bytes = base64ToBytes(payloadBase64);

    for (let offset = 0; offset < bytes.length; offset += CHUNK_SIZE) {
        const chunk = bytes.slice(offset, offset + CHUNK_SIZE);

        if (
            mode === 'withoutResponse' &&
            characteristic.writeValueWithoutResponse
        ) {
            await characteristic.writeValueWithoutResponse(chunk);
        } else if (
            mode === 'withResponse' &&
            characteristic.writeValueWithResponse
        ) {
            await characteristic.writeValueWithResponse(chunk);
        } else if (characteristic.writeValue) {
            await characteristic.writeValue(chunk);
        } else {
            throw new Error('La característica Bluetooth no permite escritura.');
        }

        await sleep(CHUNK_DELAY_MS);
    }
}

export async function printViaWebBluetooth(
    payloadBase64: string,
    printerName = DEFAULT_PRINTER_NAME,
): Promise<boolean> {
    const bluetooth = (
        navigator as Navigator & { bluetooth?: BluetoothNavigatorLike }
    ).bluetooth;

    if (!window.isSecureContext || !bluetooth?.requestDevice) {
        return false;
    }

    try {
        if (bluetooth.getAvailability) {
            const available = await bluetooth.getAvailability();

            if (!available) {
                return false;
            }
        }

        const device = await bluetooth.requestDevice({
            filters: [
                { name: printerName },
                { namePrefix: 'CY-BX' },
                { namePrefix: 'CY' },
            ],
            optionalServices: SERVICE_UUIDS,
        });

        const server = await device.gatt?.connect();

        if (!server) {
            return false;
        }

        const target = await findWritableCharacteristic(server);

        if (!target) {
            server.disconnect();

            return false;
        }

        await writePayloadToCharacteristic(
            target.characteristic,
            target.mode,
            payloadBase64,
        );

        await sleep(200);
        server.disconnect();

        return true;
    } catch (error) {
        console.warn(
            'Web Bluetooth no pudo conectar con la impresora; se intentará RawBT/HTML 58 mm.',
            error,
        );

        return false;
    }
}

function buildRawbtIntentUrl(
    payloadBase64: string,
    fallbackUrl: string,
): string {
    return `intent:base64,${payloadBase64}#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;S.browser_fallback_url=${encodeURIComponent(fallbackUrl)};end`;
}

export async function printViaRawbt(
    payloadBase64: string,
    fallbackUrl: string,
): Promise<boolean> {
    if (!/Android/i.test(navigator.userAgent)) {
        return false;
    }

    const targetUrl = withAutoprint(fallbackUrl);
    let leftPage = false;
    const onLeave = (): void => {
        leftPage = true;
    };

    window.addEventListener('blur', onLeave, { once: true });
    document.addEventListener(
        'visibilitychange',
        () => {
            if (document.visibilityState === 'hidden') {
                leftPage = true;
            }
        },
        { once: true },
    );

    window.location.href = buildRawbtIntentUrl(payloadBase64, targetUrl);

    await sleep(2500);

    return leftPage || document.visibilityState === 'hidden';
}

function openCompactFallback(url: string): void {
    const fallbackUrl = withAutoprint(url);
    const opened = window.open(fallbackUrl, '_blank');

    if (opened) {
        try {
            opened.opener = null;
        } catch {
            // El navegador puede bloquear la asignación de opener.
        }

        return;
    }

    window.location.href = fallbackUrl;
}

async function handleTicketClick(event: MouseEvent): Promise<void> {
    if (!(event.target instanceof Element)) {
        return;
    }

    const button = event.target.closest<HTMLElement>('[data-ticket-termico]');

    if (!button) {
        return;
    }

    event.preventDefault();

    if (button.dataset.ticketBusy === '1') {
        return;
    }

    const escposUrl = button.dataset.ticketEscposUrl;
    const fallbackUrl = button.dataset.ticketFallbackUrl;
    const printerName =
        button.dataset.ticketPrinter || DEFAULT_PRINTER_NAME;

    if (!escposUrl) {
        if (fallbackUrl) {
            openCompactFallback(fallbackUrl);
        }

        return;
    }

    const originalText = button.textContent;
    button.dataset.ticketBusy = '1';

    if (button instanceof HTMLButtonElement) {
        button.disabled = true;
    }

    button.textContent = 'Preparando ticket…';

    try {
        const ticket = await fetchTicketPayload(escposUrl);

        if (
            await printViaWebBluetooth(
                ticket.payload,
                ticket.printer_name || printerName,
            )
        ) {
            button.textContent = 'Enviado a impresora';
        } else if (
            ticket.fallback_url &&
            (await printViaRawbt(ticket.payload, ticket.fallback_url))
        ) {
            button.textContent = 'Abriendo RawBT…';
        } else if (ticket.fallback_url || fallbackUrl) {
            openCompactFallback(ticket.fallback_url || fallbackUrl || '');
        }
    } catch (error) {
        console.warn(
            'No se pudo preparar el ticket térmico; se abrirá la vista HTML de 58 mm.',
            error,
        );

        if (fallbackUrl) {
            openCompactFallback(fallbackUrl);
        }
    } finally {
        if (document.contains(button)) {
            window.setTimeout(() => {
                if (!document.contains(button)) {
                    return;
                }

                button.dataset.ticketBusy = '0';

                if (button instanceof HTMLButtonElement) {
                    button.disabled = false;
                }

                button.textContent = originalText;
            }, 1200);
        }
    }
}

export function initTicketTermico(): void {
    if (window.__ticketTermicoInit) {
        return;
    }

    window.__ticketTermicoInit = true;
    document.addEventListener('click', (event) => {
        void handleTicketClick(event);
    });
}

initTicketTermico();
