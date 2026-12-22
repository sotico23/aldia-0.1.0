import type { Html5Qrcode } from 'html5-qrcode';

interface LivewireComponentProxy {
    skuDuplicado: unknown;
    cerrar: () => Promise<unknown>;
    ingresarSkuManualmente: () => Promise<unknown>;
    codigoEscaneado: (codigo: string) => Promise<unknown>;
}

interface SkuCameraScannerComponent {
    scannerOpen: boolean;
    scannerStarting: boolean;
    scannerError: string;
    $nextTick: () => Promise<void>;
    $wire: LivewireComponentProxy;
    openScanner: () => Promise<void>;
    closeScanner: () => Promise<void>;
    handleDecoded: (codigo: string) => Promise<void>;
    handleEscape: () => Promise<void>;
    hasBlockingOverlay: () => boolean;
    destroy: () => void;
}

type SkuCameraScannerData = Omit<
    SkuCameraScannerComponent,
    '$nextTick' | '$wire'
>;

interface AlpineGlobal {
    data: (
        name: string,
        callback: () => SkuCameraScannerData &
            ThisType<SkuCameraScannerComponent>,
    ) => void;
}

function getCameraErrorMessage(error: unknown): string {
    const errorName = error instanceof DOMException ? error.name : '';
    const message = error instanceof Error ? error.message : String(error);
    const detail = `${errorName} ${message}`;

    if (/NotAllowedError|Permission|denied/i.test(detail)) {
        return 'Se denegó el permiso para usar la cámara. Habilítalo en la configuración del navegador e inténtalo nuevamente.';
    }

    if (
        /NotFoundError|OverconstrainedError|device not found|camera.*not found/i.test(
            detail,
        )
    ) {
        return 'No se encontró una cámara disponible en este dispositivo.';
    }

    if (/NotReadableError/i.test(detail)) {
        return 'No se pudo abrir la cámara porque está ocupada por otra aplicación. Ciérrala e inténtalo nuevamente.';
    }

    if (!window.isSecureContext) {
        return 'El acceso a la cámara requiere HTTPS o un entorno local seguro como localhost.';
    }

    return `No se pudo iniciar la cámara. ${message}`;
}

document.addEventListener('alpine:init', () => {
    const alpine = (globalThis as { Alpine?: AlpineGlobal }).Alpine;

    alpine?.data('skuCameraScanner', () => {
        let scanner: Html5Qrcode | null = null;
        let startPromise: Promise<unknown> | null = null;
        let scanHandled = false;
        let disposed = false;

        const stopScanner = async (): Promise<void> => {
            const scannerToStop = scanner;
            const pendingStart = startPromise;
            scanner = null;
            startPromise = null;

            if (!scannerToStop) {
                return;
            }

            try {
                await pendingStart?.catch(() => null);

                if (scannerToStop.isScanning) {
                    await scannerToStop.stop();
                }

                scannerToStop.clear();
            } catch (error) {
                console.error('No se pudo cerrar el escáner de cámara.', error);
            }
        };

        return {
            scannerOpen: false,
            scannerStarting: false,
            scannerError: '',

            hasBlockingOverlay(): boolean {
                return this.scannerOpen || Boolean(this.$wire?.skuDuplicado);
            },

            async openScanner(): Promise<void> {
                if (this.scannerOpen) {
                    return;
                }

                scanHandled = false;
                this.scannerError = '';
                this.scannerStarting = true;
                this.scannerOpen = true;

                await this.$nextTick();

                if (!this.scannerOpen || disposed) {
                    return;
                }

                if (!window.isSecureContext) {
                    this.scannerError =
                        'El acceso a la cámara requiere HTTPS o un entorno local seguro como localhost.';
                    this.scannerStarting = false;

                    return;
                }

                if (!navigator.mediaDevices?.getUserMedia) {
                    this.scannerError =
                        'Este navegador no permite acceder a la cámara. Prueba con un navegador actualizado en el dispositivo.';
                    this.scannerStarting = false;

                    return;
                }

                try {
                    const { Html5Qrcode, Html5QrcodeSupportedFormats } =
                        await import('html5-qrcode');

                    if (!this.scannerOpen || disposed) {
                        return;
                    }

                    const instance = new Html5Qrcode('sku-camera-reader', {
                        formatsToSupport: [
                            Html5QrcodeSupportedFormats.CODE_128,
                            Html5QrcodeSupportedFormats.CODE_39,
                            Html5QrcodeSupportedFormats.CODE_93,
                            Html5QrcodeSupportedFormats.EAN_13,
                            Html5QrcodeSupportedFormats.EAN_8,
                            Html5QrcodeSupportedFormats.UPC_A,
                            Html5QrcodeSupportedFormats.UPC_E,
                            Html5QrcodeSupportedFormats.ITF,
                            Html5QrcodeSupportedFormats.CODABAR,
                            Html5QrcodeSupportedFormats.QR_CODE,
                            Html5QrcodeSupportedFormats.DATA_MATRIX,
                        ],
                        verbose: false,
                    });

                    scanner = instance;
                    startPromise = instance.start(
                        { facingMode: 'environment' },
                        {
                            fps: 10,
                            qrbox: (viewfinderWidth, viewfinderHeight) => {
                                const width = Math.max(
                                    140,
                                    Math.min(
                                        Math.floor(viewfinderWidth * 0.8),
                                        300,
                                    ),
                                );
                                const height = Math.max(
                                    90,
                                    Math.min(
                                        Math.floor(viewfinderHeight * 0.5),
                                        180,
                                    ),
                                );

                                return { width, height };
                            },
                        },
                        (decodedText) => {
                            void this.handleDecoded(decodedText);
                        },
                        () => {},
                    );

                    await startPromise;

                    if (!this.scannerOpen || disposed) {
                        return;
                    }

                    this.scannerStarting = false;
                } catch (error) {
                    if (!this.scannerOpen || disposed) {
                        return;
                    }

                    this.scannerError = getCameraErrorMessage(error);
                    this.scannerStarting = false;
                    await stopScanner();
                }
            },

            async closeScanner(): Promise<void> {
                if (!this.scannerOpen) {
                    return;
                }

                this.scannerOpen = false;
                this.scannerStarting = false;
                await stopScanner();
            },

            async handleDecoded(rawCode: string): Promise<void> {
                if (!this.scannerOpen || scanHandled) {
                    return;
                }

                const codigo = rawCode.trim();
                if (codigo === '') {
                    return;
                }

                scanHandled = true;
                navigator.vibrate?.(80);
                await this.closeScanner();

                try {
                    await this.$wire.codigoEscaneado(codigo);
                } catch (error) {
                    console.error(
                        'No se pudo procesar el SKU escaneado.',
                        error,
                    );
                }
            },

            async handleEscape(): Promise<void> {
                if (this.scannerOpen) {
                    await this.closeScanner();

                    return;
                }

                if (this.$wire.skuDuplicado) {
                    await this.$wire.ingresarSkuManualmente();

                    return;
                }

                await this.$wire.cerrar();
            },

            destroy(): void {
                disposed = true;
                this.scannerOpen = false;
                void stopScanner();
            },
        };
    });
});
