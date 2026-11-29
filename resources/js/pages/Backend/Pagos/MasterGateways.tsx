import { Head, Link, useForm } from '@inertiajs/react';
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
}: {
    gateways: Record<Gateway, GatewayState>;
    selection: Gateway[];
    defaultGateway: Gateway | null;
}) {
    const { data, setData, put, processing, errors } = useForm({
        gateways: selection,
        default_gateway: defaultGateway ?? selection[0] ?? '',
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
                        plataforma.
                    </p>
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle>Métodos disponibles</CardTitle>
                        <CardDescription>
                            Selecciona uno o varios métodos activos y el
                            predeterminado. La conexión de esta selección con
                            los cobros de planes sigue pendiente.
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
                            Método predeterminado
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
