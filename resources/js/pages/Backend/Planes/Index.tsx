import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Check,
    Crown,
    Sparkles,
    Shield,
    CreditCard,
    Info,
    Loader2,
    Ticket,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    cancel,
    start,
} from '@/actions/App/Http/Controllers/Backend/SubscriptionCheckoutController';
import { redeem } from '@/actions/App/Http/Controllers/Backend/SubscriptionCouponController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { contacto } from '@/routes';
import type { BreadcrumbItem } from '@/types';

interface Plan {
    nombre: string;
    precio: string;
    periodo: string;
    descripcion: string;
    popular: boolean;
    caracteristicas: string[];
    payment_fingerprint: string;
}

const gatewayLabels: Record<string, string> = {
    paypal: 'PayPal',
    mercadopago: 'Mercado Pago',
    webpay: 'Webpay',
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Planes', href: '/planes' },
];

export default function PlanesIndex({
    planes,
    config,
    gateway,
    capture_mode,
    capture_default_gateway,
    trial_used,
    trial_active,
    payment_gateways,
    default_payment_gateway,
    pending_payment,
    can_redeem_coupon,
    subscription_expires_at,
}: {
    planes: Plan[];
    config: { subscriptions_active: boolean; default_currency: string };
    gateway: string;
    capture_mode: string;
    capture_default_gateway?: string | null;
    trial_used: boolean;
    trial_active: boolean;
    payment_gateways: string[];
    default_payment_gateway?: string | null;
    pending_payment?: string | null;
    can_redeem_coupon: boolean;
    subscription_expires_at?: string | null;
}) {
    const [suscribiendo, setSuscribiendo] = useState<number | null>(null);
    const couponForm = useForm({ code: '' });
    const [selectedGateway, setSelectedGateway] = useState<string>(
        capture_mode === 'single'
            ? (capture_default_gateway ?? payment_gateways[0] ?? '')
            : (default_payment_gateway ?? payment_gateways[0] ?? ''),
    );

    const suscribirse = (index: number, nombre: string) => {
        setSuscribiendo(index);
        router.post(
            '/planes/suscribirse',
            { plan: index },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSuscribiendo(null);
                    toast.success(`Suscripción al plan ${nombre} registrada.`);
                },
                onError: (errores) => {
                    setSuscribiendo(null);
                    toast.error(
                        errores.plan || 'No se pudo completar la suscripción.',
                    );
                },
                onFinish: () => setSuscribiendo(null),
            },
        );
    };

    const pagar = (index: number, plan: Plan) => {
        if (!selectedGateway) {
            toast.error('No hay una pasarela de pago disponible.');
            return;
        }
        setSuscribiendo(index);
        router.post(
            start.url(),
            {
                plan: index,
                fingerprint: plan.payment_fingerprint,
                gateway: selectedGateway,
            },
            {
                onError: (errors) =>
                    toast.error(
                        errors.plan ||
                            errors.gateway ||
                            'No se pudo iniciar el pago.',
                    ),
                onFinish: () => setSuscribiendo(null),
            },
        );
    };

    const canjearCupon = () => {
        couponForm.post(redeem.url(), {
            preserveScroll: true,
            onSuccess: () => {
                couponForm.reset();
                toast.success('Cupón canjeado. Tu suscripción fue extendida.');
            },
            onError: () =>
                toast.error(
                    'El cupón no es válido, está desactivado o ya fue canjeado.',
                ),
        });
    };

    const getPlanStyles = (plan: Plan) => {
        if (plan.popular) {
            return {
                borderColor: 'border-amber-400',
                cardBg: 'bg-white',
                shadow: 'shadow-xl shadow-amber-200/30',
                badge: 'bg-gradient-to-r from-amber-500 to-orange-500 text-white',
                button: 'bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600',
                priceColor: 'text-amber-600',
            };
        }
        if (plan.nombre === 'Gratuito') {
            return {
                borderColor: 'border-gray-200',
                cardBg: 'bg-white',
                shadow: 'shadow-sm',
                badge: 'bg-gray-100 text-gray-600',
                button: 'bg-gray-800 hover:bg-gray-700',
                priceColor: 'text-gray-800',
            };
        }
        if (plan.nombre === 'Corporativo') {
            return {
                borderColor: 'border-purple-200',
                cardBg: 'bg-white',
                shadow: 'shadow-md',
                badge: 'bg-purple-100 text-purple-700',
                button: 'bg-purple-600 hover:bg-purple-700',
                priceColor: 'text-purple-600',
            };
        }
        return {
            borderColor: 'border-gray-200',
            cardBg: 'bg-white',
            shadow: 'shadow-sm hover:shadow-md',
            badge: 'bg-gray-100 text-gray-600',
            button: 'bg-emerald-600 hover:bg-emerald-700',
            priceColor: 'text-emerald-600',
        };
    };

    return (
        <>
            <Head title="Planes" />
            <AppLayout breadcrumbs={breadcrumbs}>
                <div className="flex flex-col gap-6 p-4 md:p-6">
                    <div className="flex items-center justify-between">
                        <div>
                            <h1 className="text-2xl font-black">
                                Planes y Precios
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {config.subscriptions_active
                                    ? `Suscripciones activas · Pasarela: ${gatewayLabels[gateway] ?? gateway} · Moneda: ${config.default_currency}`
                                    : 'Las suscripciones están desactivadas en Configuración de Pagos Globales.'}
                            </p>
                        </div>
                    </div>

                    {trial_used &&
                        !trial_active &&
                        payment_gateways.length > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card p-3">
                                <span className="text-sm font-medium">
                                    Método de pago:
                                </span>
                                <div className="flex flex-wrap gap-2">
                                    {capture_mode === 'single' ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="default"
                                            disabled
                                        >
                                            {gatewayLabels[
                                                capture_default_gateway ?? ''
                                            ] ??
                                                capture_default_gateway ??
                                                '—'}
                                            (método único)
                                        </Button>
                                    ) : (
                                        payment_gateways.map((gw) => (
                                            <Button
                                                key={gw}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    selectedGateway === gw
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    setSelectedGateway(gw)
                                                }
                                            >
                                                {gatewayLabels[gw] ?? gw}
                                            </Button>
                                        ))
                                    )}
                                </div>
                            </div>
                        )}

                    {pending_payment && (
                        <div className="flex justify-end">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.get(cancel.url(pending_payment))
                                }
                            >
                                Cancelar intento pendiente
                            </Button>
                        </div>
                    )}

                    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <Card className="border-emerald-200 bg-emerald-50/50">
                            <CardHeader className="pb-2">
                                <div className="flex items-center gap-2">
                                    <Sparkles className="h-5 w-5 text-emerald-600" />
                                    <CardTitle className="text-sm font-bold text-emerald-700">
                                        {trial_active
                                            ? 'Prueba Activa'
                                            : trial_used
                                              ? 'Prueba Finalizada'
                                              : 'Prueba Gratuita'}
                                    </CardTitle>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <p className="text-sm text-emerald-600/80">
                                    {trial_active
                                        ? 'Tu prueba gratuita de 15 días está activa. Al finalizar podrás contratar un plan.'
                                        : trial_used
                                          ? 'Tu prueba gratuita ha finalizado. Selecciona un plan y realiza el pago para continuar.'
                                          : 'Activa una prueba gratuita de 15 días. No se realiza ningún cobro anticipado.'}
                                </p>
                            </CardContent>
                        </Card>

                        <Card className="border-emerald-200 bg-emerald-50/50">
                            <CardHeader className="pb-2">
                                <div className="flex items-center gap-2">
                                    <Shield className="h-5 w-5 text-emerald-600" />
                                    <CardTitle className="text-sm font-bold text-emerald-700">
                                        Sin Compromiso
                                    </CardTitle>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <p className="text-sm text-emerald-600/80">
                                    Puedes cambiar de plan en cualquier momento.
                                    Todos los planes incluyen soporte técnico y
                                    actualizaciones gratuitas.
                                </p>
                            </CardContent>
                        </Card>
                    </div>

                    {can_redeem_coupon && (
                        <Card className="border-emerald-200 bg-emerald-50/50">
                            <CardHeader className="pb-2">
                                <div className="flex items-center gap-2">
                                    <Ticket className="h-5 w-5 text-emerald-600" />
                                    <CardTitle className="text-sm font-bold text-emerald-700">
                                        Canjear cupón
                                    </CardTitle>
                                </div>
                                <p className="text-sm text-emerald-600/80">
                                    Ingresa un código para agregar días a tu
                                    suscripción.
                                    {subscription_expires_at
                                        ? ` Tu suscripción actual vence el ${new Date(
                                              subscription_expires_at,
                                          ).toLocaleDateString('es-CL')}.`
                                        : ''}
                                </p>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <Input
                                        value={couponForm.data.code}
                                        onChange={(event) =>
                                            couponForm.setData(
                                                'code',
                                                event.target.value.toUpperCase(),
                                            )
                                        }
                                        placeholder="Código del cupón"
                                        className="bg-white"
                                        autoComplete="off"
                                    />
                                    <Button
                                        type="button"
                                        className="shrink-0"
                                        disabled={
                                            couponForm.processing ||
                                            couponForm.data.code.trim() === ''
                                        }
                                        onClick={canjearCupon}
                                    >
                                        {couponForm.processing ? (
                                            <Loader2 className="mr-1 h-4 w-4 animate-spin" />
                                        ) : (
                                            <Ticket className="mr-1 h-4 w-4" />
                                        )}
                                        Canjear cupón
                                    </Button>
                                </div>
                                {couponForm.errors.code && (
                                    <p className="text-sm text-destructive">
                                        {couponForm.errors.code}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    )}

                    <div className="flex flex-wrap justify-center gap-6">
                        {planes.map((plan, index) => {
                            const styles = getPlanStyles(plan);
                            return (
                                <div
                                    key={index}
                                    className={`relative w-full rounded-2xl border-2 sm:max-w-[280px] ${styles.borderColor} ${styles.cardBg} ${styles.shadow} p-6 transition-all`}
                                >
                                    {plan.popular && (
                                        <div className="absolute -top-3 left-1/2 -translate-x-1/2">
                                            <Badge className="border-0 bg-gradient-to-r from-amber-500 to-orange-500 px-4 py-1 text-xs font-bold text-white">
                                                <Crown className="mr-1 h-3 w-3" />
                                                Más popular
                                            </Badge>
                                        </div>
                                    )}

                                    <div className="mb-4 text-center">
                                        <h3 className="text-lg font-bold text-foreground">
                                            {plan.nombre}
                                        </h3>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {plan.descripcion}
                                        </p>
                                    </div>

                                    <div className="mb-6 text-center">
                                        <span
                                            className={`text-4xl font-extrabold ${styles.priceColor}`}
                                        >
                                            {plan.precio}
                                        </span>
                                        <span className="ml-1 text-sm text-muted-foreground">
                                            {plan.periodo}
                                        </span>
                                    </div>

                                    <ul className="mb-6 space-y-3">
                                        {plan.caracteristicas.map(
                                            (caract, i) => (
                                                <li
                                                    key={i}
                                                    className="flex items-start gap-2 text-sm text-muted-foreground"
                                                >
                                                    <Check className="mt-0.5 h-4 w-4 flex-shrink-0 text-green-500" />
                                                    {caract}
                                                </li>
                                            ),
                                        )}
                                    </ul>

                                    {plan.nombre === 'Corporativo' ? (
                                        <Button className="w-full" asChild>
                                            <Link href={contacto.url()}>
                                                <Info className="mr-1 h-4 w-4" />
                                                Contactar ventas
                                            </Link>
                                        </Button>
                                    ) : plan.nombre === 'Gratuito' ? (
                                        <p className="text-center text-xs text-muted-foreground">
                                            Plan actual
                                        </p>
                                    ) : (
                                        <Button
                                            className={`w-full ${styles.button}`}
                                            disabled={
                                                !config.subscriptions_active ||
                                                (trial_used &&
                                                    (trial_active ||
                                                        payment_gateways.length ===
                                                            0 ||
                                                        !selectedGateway)) ||
                                                suscribiendo !== null
                                            }
                                            onClick={() =>
                                                trial_used
                                                    ? pagar(index, plan)
                                                    : suscribirse(
                                                          index,
                                                          plan.nombre,
                                                      )
                                            }
                                        >
                                            {suscribiendo === index ? (
                                                <Loader2 className="mr-1 h-4 w-4 animate-spin" />
                                            ) : (
                                                <CreditCard className="mr-1 h-4 w-4" />
                                            )}
                                            {suscribiendo === index
                                                ? 'Procesando...'
                                                : trial_used
                                                  ? payment_gateways.length ===
                                                    0
                                                      ? 'Sin pasarela disponible'
                                                      : `Pagar con ${gatewayLabels[selectedGateway] ?? selectedGateway}`
                                                  : 'Iniciar prueba gratuita'}
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    <div className="text-center">
                        <p className="text-xs text-muted-foreground">
                            ¿Necesitas ayuda para elegir un plan?{' '}
                            <Link
                                href={contacto.url()}
                                className="font-medium text-primary hover:underline"
                            >
                                Contáctanos
                            </Link>
                        </p>
                    </div>
                </div>
            </AppLayout>
        </>
    );
}
