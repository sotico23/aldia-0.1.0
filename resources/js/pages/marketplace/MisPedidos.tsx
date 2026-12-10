import { Head, Link } from '@inertiajs/react';
import {
    Package,
    Clock,
    CheckCircle2,
    Truck,
    XCircle,
    ArrowRight,
    MessageSquare,
    ShoppingBag,
    Store,
} from 'lucide-react';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
import { useCountry } from '@/hooks/use-country';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { show as showStore } from '@/routes/marketplace';
import { ver as showOrder } from '@/routes/pedidos';
import { show as showReceivedOrder } from '@/routes/pedidos-recibidos';

interface PedidoItem {
    id: number;
    nombre_producto: string;
    cantidad: number;
    precio_unitario: number;
    subtotal: number;
}

interface Conversacion {
    id: number;
}

interface Pedido {
    id: number;
    numero_pedido: string;
    estado: string;
    total: number;
    created_at: string;
    public_profile?: {
        title: string;
        slug: string;
    };
    items: PedidoItem[];
    conversacion?: Conversacion;
    cliente?: { id: number; name: string };
}

interface Props {
    compras: Pedido[];
    ventas: Pedido[];
}

const estadoColores: Record<string, string> = {
    pendiente:
        'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400',
    confirmado:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400',
    preparando:
        'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-400',
    enviado:
        'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400',
    entregado:
        'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400',
    cancelado: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400',
};

const estadoIconos: Record<string, any> = {
    pendiente: Clock,
    confirmado: CheckCircle2,
    preparando: Package,
    enviado: Truck,
    entregado: CheckCircle2,
    cancelado: XCircle,
};

function renderPedidos(
    pedidos: Pedido[],
    showCliente: boolean = false,
    locale: string = 'es-CL',
    currencyCode?: string,
) {
    if (pedidos.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-12 text-center">
                <Package className="mb-3 h-12 w-12 text-slate-300" />
                <p className="font-medium text-slate-500">
                    {showCliente
                        ? 'No tienes ventas aún'
                        : 'No hay pedidos en esta sección'}
                </p>
            </div>
        );
    }

    return (
        <div className="space-y-4">
            {pedidos.map((pedido) => {
                const detailsUrl = showCliente
                    ? showReceivedOrder.url(pedido.id)
                    : showOrder.url(pedido.id);
                const store = pedido.public_profile;
                const storeUrl = store?.slug ? showStore.url(store.slug) : null;
                const Icon = estadoIconos[pedido.estado] || Clock;
                const colorClass =
                    estadoColores[pedido.estado] ||
                    'bg-slate-100 text-slate-800';

                return (
                    <div
                        key={pedido.id}
                        className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900"
                    >
                        <div className="flex min-w-0 flex-col gap-3 @min-[34rem]:flex-row @min-[34rem]:items-center @min-[34rem]:justify-between">
                            <div>
                                <div className="flex min-w-0 flex-wrap items-center gap-2">
                                    <h3
                                        className="min-w-0 text-base font-semibold [overflow-wrap:anywhere] text-slate-900 sm:text-lg dark:text-white"
                                        title={pedido.numero_pedido}
                                    >
                                        <Link
                                            href={detailsUrl}
                                            className="rounded-sm hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-primary"
                                        >
                                            {pedido.numero_pedido}
                                        </Link>
                                    </h3>
                                    <span
                                        className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ${colorClass}`}
                                    >
                                        <Icon className="h-3 w-3" />
                                        {pedido.estado.charAt(0).toUpperCase() +
                                            pedido.estado.slice(1)}
                                    </span>
                                </div>
                                <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                    {showCliente ? (
                                        `Cliente: ${pedido.cliente?.name || 'Cliente'}`
                                    ) : (
                                        <>
                                            Tienda:{' '}
                                            {storeUrl ? (
                                                <a
                                                    href={storeUrl}
                                                    className="rounded-sm font-medium text-primary underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-primary"
                                                >
                                                    {store?.title || 'Tienda'}
                                                </a>
                                            ) : (
                                                store?.title || 'Tienda'
                                            )}
                                        </>
                                    )}
                                </p>
                                <p className="text-sm text-slate-500">
                                    {new Date(
                                        pedido.created_at,
                                    ).toLocaleDateString(locale, {
                                        year: 'numeric',
                                        month: 'long',
                                        day: 'numeric',
                                    })}
                                </p>
                            </div>
                            <div className="sm:text-right">
                                <p className="text-xl font-bold text-primary sm:text-2xl">
                                    {formatCurrency(pedido.total, currencyCode)}
                                </p>
                                <p className="text-sm text-slate-500">
                                    {pedido.items?.length || 0} producto(s)
                                </p>
                            </div>
                        </div>

                        <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                            {storeUrl && (
                                <>
                                    <a
                                        href={storeUrl}
                                        className="text-sm text-slate-600 hover:text-primary dark:text-slate-400"
                                    >
                                        {showCliente
                                            ? 'Mi tienda'
                                            : 'Ver tienda'}
                                    </a>
                                    <span className="text-slate-300">|</span>
                                </>
                            )}
                            {pedido.conversacion && (
                                <>
                                    <Link
                                        href={`/conversaciones-pedidos/${pedido.conversacion.id}/chat`}
                                        className="flex items-center gap-1 text-sm text-primary hover:underline"
                                    >
                                        <MessageSquare className="h-4 w-4" />
                                        Chat
                                    </Link>
                                    <span className="text-slate-300">|</span>
                                </>
                            )}
                            <Link
                                href={detailsUrl}
                                className="flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                            >
                                Ver detalles
                                <ArrowRight className="h-4 w-4" />
                            </Link>
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

export default function MisPedidos({ compras, ventas }: Props) {
    const { currency } = useCountry();
    const tieneDatos = compras.length > 0 || ventas.length > 0;

    if (!tieneDatos) {
        return (
            <AppLayout
                breadcrumbs={[
                    { title: 'Dashboard', href: '/dashboard' },
                    { title: 'Mis Pedidos', href: '/mis-pedidos' },
                ]}
            >
                <Head title="Mis Pedidos" />

                <div className="mx-auto w-full max-w-4xl min-w-0 px-4 py-8 sm:px-6">
                    <h1 className="text-xl font-bold text-slate-900 sm:text-2xl dark:text-white">
                        Mis Pedidos
                    </h1>
                    <p className="mt-1 text-slate-600 dark:text-slate-400">
                        Aquí puedes ver el estado de todos tus pedidos
                    </p>

                    <div className="mt-8 rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-slate-200 sm:p-12 dark:bg-slate-900 dark:ring-slate-800">
                        <Package className="mx-auto h-16 w-16 text-slate-300" />
                        <h2 className="mt-4 text-lg font-semibold text-slate-900 dark:text-white">
                            No tienes pedidos aún
                        </h2>
                        <p className="mt-2 text-slate-600 dark:text-slate-400">
                            Explora las tiendas y realiza tu primer pedido
                        </p>
                        <Link
                            href="/tienda"
                            className="mt-6 inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                        >
                            Explorar tiendas
                        </Link>
                    </div>
                </div>
            </AppLayout>
        );
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Mis Pedidos', href: '/mis-pedidos' },
            ]}
        >
            <Head title="Mis Pedidos" />

            <div className="@container mx-auto w-full max-w-4xl min-w-0 px-3 py-5 sm:px-4">
                <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                    Mis Pedidos
                </h1>
                <p className="mt-1 text-slate-600 dark:text-slate-400">
                    Aquí puedes ver el estado de todos tus pedidos
                </p>

                {compras.length > 0 && (
                    <div className="mt-8">
                        <Card className="overflow-hidden border-slate-200 dark:border-slate-800">
                            <CardHeader className="bg-emerald-50/50 dark:bg-emerald-900/20">
                                <div className="flex items-center gap-3">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600 dark:bg-emerald-900/50">
                                        <ShoppingBag className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <CardTitle className="text-xl font-bold">
                                            Mis Compras
                                        </CardTitle>
                                        <CardDescription>
                                            Pedidos que has realizado en el
                                            marketplace.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-4">
                                {renderPedidos(
                                    compras,
                                    false,
                                    currency.locale,
                                    currency.code,
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {ventas.length > 0 && (
                    <div className="mt-8">
                        <Card className="overflow-hidden border-slate-200 dark:border-slate-800">
                            <CardHeader className="bg-green-50/50 dark:bg-green-900/20">
                                <div className="flex items-center gap-3">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-green-100 text-green-600 dark:bg-green-900/50">
                                        <Store className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <CardTitle className="text-xl font-bold">
                                            Mis Ventas
                                        </CardTitle>
                                        <CardDescription>
                                            Pedidos de tus clientes.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-4">
                                {renderPedidos(
                                    ventas,
                                    true,
                                    currency.locale,
                                    currency.code,
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
