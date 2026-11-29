import { Head, Link, useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Http/Controllers/Backend/PlatformPaymentConfigController';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';

type Gateway = 'paypal' | 'mercadopago' | 'webpay';
type GatewayState = {
    active: boolean;
    configured: boolean;
    available: boolean;
};
const labels: Record<Gateway, string> = {
    paypal: 'PayPal',
    mercadopago: 'Mercado Pago',
    webpay: 'Webpay',
};
const methods: Gateway[] = ['paypal', 'mercadopago', 'webpay'];

export default function PlatformPaymentConfig({
    config,
    gateways,
}: {
    config: {
        use_platform_config: boolean;
        platform_gateways: Gateway[] | null;
        platform_default_gateway: Gateway | null;
    };
    gateways: Record<Gateway, GatewayState>;
}) {
    const { hasPermission } = usePermissions();
    const canEdit = hasPermission('admin.configuracion.edit');
    const { data, setData, post, processing, errors } = useForm({
        use_platform_config: config.use_platform_config,
        platform_gateways: config.platform_gateways ?? [],
        platform_default_gateway: config.platform_default_gateway ?? '',
    });
    const toggleGateway = (gateway: Gateway, checked: boolean) => {
        const selected = checked
            ? [...data.platform_gateways, gateway]
            : data.platform_gateways.filter((item) => item !== gateway);
        setData((previous) => ({
            ...previous,
            platform_gateways: selected,
            platform_default_gateway: selected.includes(
                previous.platform_default_gateway as Gateway,
            )
                ? previous.platform_default_gateway
                : (selected[0] ?? ''),
        }));
    };
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pagos en Línea', href: '/webpay/config' },
                { title: 'Pago Plataforma', href: '/pagos/plataforma' },
            ]}
        >
            <Head title="Pago Plataforma" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold">
                        Métodos de pago de la plataforma
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Selecciona los métodos habilitados y configurados por el
                        usuario Master.
                    </p>
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle>Plataforma principal</CardTitle>
                        <CardDescription>
                            Usa las credenciales administradas por el Master.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="flex items-center justify-between gap-4">
                            <label htmlFor="platform-toggle">
                                Usar plataforma de pago principal
                            </label>
                            <Switch
                                id="platform-toggle"
                                checked={data.use_platform_config}
                                onCheckedChange={(checked) =>
                                    setData('use_platform_config', checked)
                                }
                                disabled={!canEdit || processing}
                            />
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>Métodos disponibles</CardTitle>
                        <CardDescription>
                            Selecciona uno o varios y define el predeterminado.
                            Esta selección se aplicará a los cobros en la
                            siguiente fase.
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
                                        htmlFor={gateway}
                                        className="font-medium"
                                    >
                                        {labels[gateway]}
                                    </label>
                                    <p className="text-sm text-muted-foreground">
                                        {!gateways[gateway].active
                                            ? 'Desactivado por Master'
                                            : !gateways[gateway].configured
                                              ? 'Configuración incompleta'
                                              : 'Disponible'}
                                    </p>
                                </div>
                                <Switch
                                    id={gateway}
                                    checked={data.platform_gateways.includes(
                                        gateway,
                                    )}
                                    onCheckedChange={(checked) =>
                                        toggleGateway(gateway, checked)
                                    }
                                    disabled={
                                        !canEdit ||
                                        processing ||
                                        (!gateways[gateway].available &&
                                            !data.platform_gateways.includes(
                                                gateway,
                                            ))
                                    }
                                />
                            </div>
                        ))}
                        {errors.platform_gateways && (
                            <p className="text-sm text-destructive">
                                {errors.platform_gateways}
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
                            value={data.platform_default_gateway}
                            onChange={(event) =>
                                setData(
                                    'platform_default_gateway',
                                    event.target.value,
                                )
                            }
                            disabled={!canEdit || processing}
                        >
                            <option value="">Selecciona un método</option>
                            {data.platform_gateways.map((gateway) => (
                                <option key={gateway} value={gateway}>
                                    {labels[gateway]}
                                </option>
                            ))}
                        </select>
                        {errors.platform_default_gateway && (
                            <p className="text-sm text-destructive">
                                {errors.platform_default_gateway}
                            </p>
                        )}
                        <Button
                            disabled={!canEdit || processing}
                            onClick={() =>
                                post(update.url(), { preserveScroll: true })
                            }
                        >
                            Guardar configuración
                        </Button>
                    </CardContent>
                </Card>
                <div className="flex flex-wrap gap-3 text-sm">
                    <Link
                        href="/paypal/config"
                        className="text-primary underline"
                    >
                        PayPal
                    </Link>
                    <Link
                        href="/mercadopago/config"
                        className="text-primary underline"
                    >
                        Mercado Pago
                    </Link>
                    <Link
                        href="/webpay/config"
                        className="text-primary underline"
                    >
                        Webpay
                    </Link>
                </div>
            </div>
        </AppLayout>
    );
}
