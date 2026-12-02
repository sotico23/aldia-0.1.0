import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { index, update } from '@/actions/App/Http/Controllers/Backend/MasterPaymentGatewayController';

type Gateway = 'paypal' | 'mercadopago' | 'webpay';
type GatewayState = {
    active: boolean;
    configured: boolean;
    available: boolean;
};
type CaptureMode = 'single' | 'multiple';
const names: Record<Gateway, string> = {
    paypal: 'PayPal',
    mercadopago: 'Mercado Pago',
    webpay: 'Webpay',
};
const methods: Gateway[] = ['paypal', 'mercadopago', 'webpay'];

export default function MasterGateways({
    gateways,
    selection,
    defaultGateway,
    captureMode = 'single',
    captureDefault = null,
}: {
    gateways: Record<Gateway, GatewayState>;
    selection: Gateway[];
    defaultGateway: Gateway | null;
    captureMode?: CaptureMode;
    captureDefault: string | null;
}) {
    const { data, setData, put, processing, errors } = useForm({
        gateways: selection,
        default_gateway: defaultGateway ?? selection[0] ?? '',
    });

    const { data: captureData, setData: setCaptureData, processing: captureProcessing } =
        useForm({
            payment_capture_mode: captureMode,
            payment_default_gateway: captureDefault ?? '',
        });

    const toggle = (gateway: Gateway, checked: boolean) => {
        const selected = checked
            ? [...data.gateways, gateway]
            : data.gateways.filter((item) => item !== gateway);
        setData((previous) => ({
            ...previous,
            gateways: selected,
            default_gateway: selected.includes(
                previous.default_gateway as Gateway,
            )
                ? previous.default_gateway
                : (selected[0] ?? ''),
        }));
    };

    const availableGateways = methods.filter(
        (g) => gateways[g]?.available,
    );

    const isDefaultAvailable = (gateway: Gateway) =>
        availableGateways.includes(gateway);

    const handleSaveCapture = async (e: React.FormEvent) => {
        e.preventDefault();
        const payload = {
            payment_capture_mode: captureData.payment_capture_mode,
            payment_default_gateway:
                captureData.payment_default_gateway || null,
        };

        try {
            const response = await axios.put(
                '/configuracion-web/gateway-settings/capture',
                payload,
            );
            if (response.data.success) {
                // eslint-disable-next-line no-alert
                alert(response.data.message || 'Modo de captación guardado.');
            }
        } catch (error: any) {
            const msg =
                error.response?.data?.message ||
                'No se pudo guardar el modo de captación.';
            // eslint-disable-next-line no-alert
            alert(msg);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pagos en Línea', href: index.url() },
                {
                    title: 'Pasarelas de la plataforma',
                    href: index.url(),
                },
            ]}
        >
            <Head title="Pasarelas de la plataforma" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold">
                        Pasarelas de la plataforma
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Elige los métodos configurados para los pagos de la
                        plataforma y cómo se captarán los cobros.
                    </p>
                </div>

                {/* Selección de métodos disponibles (plataforma) */}
                <Card>
                    <CardHeader>
                        <CardTitle>Métodos disponibles</CardTitle>
                        <CardDescription>
                            Selecciona uno o varios métodos activos y el
                            predeterminado para los cobros de suscripciones y
                            planes.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {methods.map((gateway) => (
                            <div
                                key={gateway}
                                className="flex items-center justify-between gap-4 rounded-lg border p-4"
                            >
                                <div>
                                    <label
                                        className="font-medium"
                                        htmlFor={gateway}
                                    >
                                        {names[gateway]}
                                    </label>
                                    <p className="text-sm text-muted-foreground">
                                        {!gateways[gateway].active
                                            ? 'Desactivado'
                                            : !gateways[gateway].configured
                                              ? 'Credenciales incompletas'
                                              : 'Listo para seleccionar'}
                                    </p>
                                </div>
                                <Switch
                                    id={gateway}
                                    checked={data.gateways.includes(gateway)}
                                    onCheckedChange={(checked) =>
                                        toggle(gateway, checked)
                                    }
                                    disabled={
                                        processing ||
                                        (!gateways[gateway].available &&
                                            !data.gateways.includes(gateway))
                                    }
                                />
                            </div>
                        ))}
                        {errors.gateways && (
                            <p className="text-sm text-destructive">
                                {errors.gateways}
                            </p>
                        )}
                        <label
                            htmlFor="default-gateway"
                            className="block text-sm font-medium"
                        >
                            Método predeterminado (plataforma)
                        </label>
                        <select
                            id="default-gateway"
                            className="w-full rounded-md border bg-background p-2"
                            value={data.default_gateway}
                            onChange={(event) =>
                                setData('default_gateway', event.target.value)
                            }
                            disabled={processing}
                        >
                            <option value="">Selecciona un método</option>
                            {data.gateways.map((gateway) => (
                                <option key={gateway} value={gateway}>
                                    {names[gateway]}
                                </option>
                            ))}
                        </select>
                        {errors.default_gateway && (
                            <p className="text-sm text-destructive">
                                {errors.default_gateway}
                            </p>
                        )}
                        <Button
                            disabled={processing}
                            onClick={() =>
                                put(update.url(), { preserveScroll: true })
                            }
                        >
                            Guardar selección
                        </Button>
                    </CardContent>
                </Card>

                {/* Modo de captación de cobros */}
                <Card>
                    <CardHeader>
                        <CardTitle>Modo de captación de cobros</CardTitle>
                        <CardDescription>
                            Define cómo se inicia el cobro en suscripciones
                            ({'/planes'}) y pagos generales.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label
                                className={`flex items-center gap-2 rounded-lg border p-3 cursor-pointer transition ${
                                    captureData.payment_capture_mode === 'single'
                                        ? 'bg-primary/5 border-primary ring-2 ring-primary/20'
                                        : 'border-border hover:bg-muted/50'
                                }`}
                                onClick={() =>
                                    setCaptureData(
                                        'payment_capture_mode',
                                        'single',
                                    )
                                }
                            >
                                <input
                                    type="radio"
                                    name="capture_mode"
                                    value="single"
                                    checked={
                                        captureData.payment_capture_mode ===
                                        'single'
                                    }
                                    onChange={() =>
                                        setCaptureData(
                                            'payment_capture_mode',
                                            'single',
                                        )
                                    }
                                    className="form-radio h-4 w-4 text-primary"
                                    readOnly
                                />
                                <div>
                                    <h3 className="font-semibold">
                                        Método único
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        Se forza un solo gateway para todos los
                                        cobros.
                                    </p>
                                </div>
                            </label>
                            <label
                                className={`flex items-center gap-2 rounded-lg border p-3 cursor-pointer transition ${
                                    captureData.payment_capture_mode === 'multiple'
                                        ? 'bg-primary/5 border-primary ring-2 ring-primary/20'
                                        : 'border-border hover:bg-muted/50'
                                }`}
                                onClick={() =>
                                    setCaptureData(
                                        'payment_capture_mode',
                                        'multiple',
                                    )
                                }
                            >
                                <input
                                    type="radio"
                                    name="capture_mode"
                                    value="multiple"
                                    checked={
                                        captureData.payment_capture_mode ===
                                        'multiple'
                                    }
                                    onChange={() =>
                                        setCaptureData(
                                            'payment_capture_mode',
                                            'multiple',
                                        )
                                    }
                                    className="form-radio h-4 w-4 text-primary"
                                    readOnly
                                />
                                <div>
                                    <h3 className="font-semibold">
                                        Ofrecer las 3 opciones
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        El cliente elige entre las pasarelas
                                        habilitadas.
                                    </p>
                                </div>
                            </label>
                        </div>

                        <div className="space-y-2">
                            <label
                                htmlFor="capture-default-gateway"
                                className="block text-sm font-medium"
                            >
                                Método predeterminado para cobros
                            </label>
                            <select
                                id="capture-default-gateway"
                                className="w-full rounded-md border bg-background p-2"
                                value={captureData.payment_default_gateway}
                                onChange={(event) =>
                                    setCaptureData(
                                        'payment_default_gateway',
                                        event.target.value,
                                    )
                                }
                                disabled={captureProcessing}
                            >
                                <option value="">Selecciona un método</option>
                                {availableGateways.map((gateway) => (
                                    <option
                                        key={gateway}
                                        value={gateway}
                                        disabled={!isDefaultAvailable(gateway)}
                                    >
                                        {names[gateway as Gateway]} {(!isDefaultAvailable(gateway)
                                        ? '(no disponible)'
                                        : '')}
                                    </option>
                                ))}
                            </select>
                            {captureData.payment_default_gateway &&
                                !isDefaultAvailable(
                                    captureData
                                        .payment_default_gateway as Gateway,
                                ) && (
                                    <p className="text-sm text-destructive">
                                        El método predeterminado no está
                                        disponible. Selecciona uno habilitado.
                                    </p>
                                )}
                        </div>

                        <Button
                            disabled={captureProcessing}
                            onClick={handleSaveCapture}
                        >
                            {captureProcessing ? 'Guardando...' : 'Guardar modo de captación'}
                        </Button>
                    </CardContent>
                </Card>

                <div className="flex flex-wrap gap-4 text-sm">
                    <Link
                        href="/paypal/config"
                        className="text-primary underline"
                    >
                        Configurar PayPal
                    </Link>
                    <Link
                        href="/mercadopago/config"
                        className="text-primary underline"
                    >
                        Configurar Mercado Pago
                    </Link>
                    <Link
                        href="/webpay/config"
                        className="text-primary underline"
                    >
                        Configurar Webpay
                    </Link>
                </div>
            </div>
        </AppLayout>
    );
}
