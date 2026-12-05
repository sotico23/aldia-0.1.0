import { router, useForm } from '@inertiajs/react';
import axios from 'axios';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    History,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Ticket,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy,
    store,
    update,
} from '@/actions/App/Http/Controllers/Backend/SubscriptionCouponController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

export interface SubscriptionCoupon {
    id: number;
    code: string;
    days: number;
    active: boolean;
    businesses_count?: number;
}

interface CouponFormData {
    code: string;
    days: number;
    active: boolean;
}

const emptyCoupon: CouponFormData = {
    code: '',
    days: 30,
    active: true,
};

interface CouponRedemption {
    id: string;
    coupon_code: string;
    user_name: string;
    user_email: string;
    days: number;
    redeemed_at: string;
    subscription_expires_at: string | null;
}

interface RedemptionsMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

const emptyRedemptionsMeta: RedemptionsMeta = {
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
};

const redemptionsUrl = '/configuracion-web/cupones-suscripcion/redenciones';

const redemptionDateFormatter = new Intl.DateTimeFormat('es-CL', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

const subscriptionDateFormatter = new Intl.DateTimeFormat('es-CL', {
    dateStyle: 'medium',
});

function formatRedemptionDate(value: string): string {
    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? '—'
        : redemptionDateFormatter.format(date);
}

function formatSubscriptionDate(value: string | null): string {
    if (!value) {
        return 'Sin suscripción vigente';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? '—'
        : subscriptionDateFormatter.format(date);
}

function formatDays(days: number): string {
    return `${days} ${days === 1 ? 'día' : 'días'}`;
}

export function SubscriptionCouponsSkeleton() {
    return (
        <Card>
            <CardHeader>
                <div className="h-5 w-48 animate-pulse rounded bg-muted" />
                <div className="h-4 w-80 max-w-full animate-pulse rounded bg-muted" />
            </CardHeader>
            <CardContent>
                <div className="h-32 animate-pulse rounded-lg bg-muted" />
            </CardContent>
        </Card>
    );
}

export default function SubscriptionCouponsTab({
    coupons,
}: {
    coupons: SubscriptionCoupon[];
}) {
    const [isOpen, setIsOpen] = useState(false);
    const [editing, setEditing] = useState<SubscriptionCoupon | null>(null);
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const [redemptionsOpen, setRedemptionsOpen] = useState(false);
    const [redemptions, setRedemptions] = useState<CouponRedemption[]>([]);
    const [redemptionsMeta, setRedemptionsMeta] =
        useState<RedemptionsMeta>(emptyRedemptionsMeta);
    const [redemptionsLoading, setRedemptionsLoading] = useState(false);
    const [redemptionsError, setRedemptionsError] = useState<string | null>(
        null,
    );
    const [redemptionsPage, setRedemptionsPage] = useState(1);
    const [redemptionSearch, setRedemptionSearch] = useState('');
    const [debouncedRedemptionSearch, setDebouncedRedemptionSearch] =
        useState('');
    const [redemptionsReload, setRedemptionsReload] = useState(0);
    const { data, setData, post, put, processing, errors, reset, clearErrors } =
        useForm<CouponFormData>(emptyCoupon);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setRedemptionsPage(1);
            setDebouncedRedemptionSearch(redemptionSearch.trim());
        }, 350);

        return () => window.clearTimeout(timer);
    }, [redemptionSearch]);

    useEffect(() => {
        if (!redemptionsOpen) {
            return;
        }

        let cancelled = false;

        const loadRedemptions = async () => {
            setRedemptionsLoading(true);
            setRedemptionsError(null);

            try {
                const { data } = await axios.get(redemptionsUrl, {
                    params: {
                        page: redemptionsPage,
                        per_page: 15,
                        search: debouncedRedemptionSearch,
                    },
                });

                if (!cancelled) {
                    setRedemptions(data.data);
                    setRedemptionsMeta(data.meta);
                }
            } catch {
                if (!cancelled) {
                    setRedemptionsError(
                        'No se pudieron cargar los canjes. Intenta nuevamente.',
                    );
                }
            } finally {
                if (!cancelled) {
                    setRedemptionsLoading(false);
                }
            }
        };

        void loadRedemptions();

        return () => {
            cancelled = true;
        };
    }, [
        redemptionsOpen,
        redemptionsPage,
        debouncedRedemptionSearch,
        redemptionsReload,
    ]);

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setIsOpen(true);
    };

    const openEdit = (coupon: SubscriptionCoupon) => {
        clearErrors();
        setEditing(coupon);
        setData({
            code: coupon.code,
            days: coupon.days,
            active: coupon.active,
        });
        setIsOpen(true);
    };

    const openRedemptions = () => {
        setRedemptionsPage(1);
        setRedemptionSearch('');
        setDebouncedRedemptionSearch('');
        setRedemptionsOpen(true);
    };

    const goToRedemptionsPage = (page: number) => {
        if (
            redemptionsLoading ||
            page < 1 ||
            page > redemptionsMeta.last_page ||
            page === redemptionsPage
        ) {
            return;
        }

        setRedemptionsPage(page);
    };

    const submit = () => {
        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setIsOpen(false);
                toast.success(editing ? 'Cupón actualizado.' : 'Cupón creado.');
                router.reload({ only: ['subscriptionCoupons'] });
            },
            onError: () =>
                toast.error('Revisa los datos ingresados para el cupón.'),
        };

        if (editing) {
            put(update.url(editing.id), options);
        } else {
            post(store.url(), options);
        }
    };

    const remove = (coupon: SubscriptionCoupon) => {
        if (!window.confirm(`¿Eliminar el cupón ${coupon.code}?`)) {
            return;
        }

        setDeletingId(coupon.id);

        router.delete(destroy.url(coupon.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                toast.success('Cupón eliminado.');
                router.reload({ only: ['subscriptionCoupons'] });
            },
            onError: () => toast.error('No se pudo eliminar el cupón.'),
            onFinish: () => setDeletingId(null),
        });
    };

    return (
        <>
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <Ticket className="h-5 w-5" />
                            Cupones de suscripción
                        </CardTitle>
                        <CardDescription>
                            Crea códigos que otorgan días de suscripción a los
                            usuarios que los canjean.
                        </CardDescription>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="shrink-0"
                            onClick={openRedemptions}
                        >
                            <History className="mr-1 h-4 w-4" />
                            Ver canjes
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="shrink-0"
                            onClick={openCreate}
                        >
                            <Plus className="mr-1 h-4 w-4" />
                            Nuevo cupón
                        </Button>
                    </div>
                </CardHeader>
                <CardContent>
                    {coupons.length === 0 ? (
                        <div className="rounded-lg border border-dashed py-10 text-center">
                            <Ticket className="mx-auto mb-2 h-8 w-8 text-muted-foreground" />
                            <p className="text-sm font-medium">
                                Todavía no hay cupones
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Crea un cupón para agregar días de suscripción.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full min-w-[560px] text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">
                                            Código
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Duración
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Canjes
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Estado
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {coupons.map((coupon) => (
                                        <tr
                                            key={coupon.id}
                                            className="border-t"
                                        >
                                            <td className="px-3 py-3 font-mono font-semibold">
                                                {coupon.code}
                                            </td>
                                            <td className="px-3 py-3">
                                                <span className="inline-flex items-center gap-1">
                                                    <CalendarDays className="h-4 w-4 text-muted-foreground" />
                                                    {coupon.days}{' '}
                                                    {coupon.days === 1
                                                        ? 'día'
                                                        : 'días'}
                                                </span>
                                            </td>
                                            <td className="px-3 py-3">
                                                {coupon.businesses_count ?? 0}
                                            </td>
                                            <td className="px-3 py-3">
                                                <Badge
                                                    className={
                                                        coupon.active
                                                            ? 'bg-emerald-600 text-white'
                                                            : 'bg-slate-500 text-white'
                                                    }
                                                >
                                                    {coupon.active
                                                        ? 'Activo'
                                                        : 'Inactivo'}
                                                </Badge>
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Editar cupón ${coupon.code}`}
                                                        onClick={() =>
                                                            openEdit(coupon)
                                                        }
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="text-destructive"
                                                        disabled={
                                                            deletingId ===
                                                            coupon.id
                                                        }
                                                        aria-label={`Eliminar cupón ${coupon.code}`}
                                                        onClick={() =>
                                                            remove(coupon)
                                                        }
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Editar cupón' : 'Nuevo cupón'}
                        </DialogTitle>
                        <DialogDescription>
                            El cupón se podrá canjear una sola vez por cada
                            cuenta.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="subscription-coupon-code">
                                Código
                            </Label>
                            <Input
                                id="subscription-coupon-code"
                                value={data.code}
                                onChange={(event) =>
                                    setData(
                                        'code',
                                        event.target.value
                                            .toUpperCase()
                                            .replace(/[^A-Z0-9_-]/g, ''),
                                    )
                                }
                                placeholder="EJ: PLAN-30-DIAS"
                                autoComplete="off"
                            />
                            {errors.code && (
                                <p className="text-sm text-destructive">
                                    {errors.code}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="subscription-coupon-days">
                                Días de suscripción
                            </Label>
                            <Input
                                id="subscription-coupon-days"
                                type="number"
                                min={1}
                                max={3650}
                                value={data.days}
                                onChange={(event) =>
                                    setData(
                                        'days',
                                        Math.max(
                                            1,
                                            Number(event.target.value) || 1,
                                        ),
                                    )
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Puede ser 1 día, 30 días, 365 días, etc.
                            </p>
                            {errors.days && (
                                <p className="text-sm text-destructive">
                                    {errors.days}
                                </p>
                            )}
                        </div>

                        <div className="flex items-center justify-between gap-4 rounded-lg border p-3">
                            <div>
                                <Label htmlFor="subscription-coupon-active">
                                    Cupón activo
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Solo los cupones activos se pueden canjear.
                                </p>
                            </div>
                            <Switch
                                id="subscription-coupon-active"
                                checked={data.active}
                                onCheckedChange={(checked) =>
                                    setData('active', Boolean(checked))
                                }
                            />
                        </div>
                        {errors.active && (
                            <p className="text-sm text-destructive">
                                {errors.active}
                            </p>
                        )}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => setIsOpen(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            disabled={processing || data.code.trim() === ''}
                            onClick={submit}
                        >
                            {processing ? 'Guardando...' : 'Guardar cupón'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={redemptionsOpen} onOpenChange={setRedemptionsOpen}>
                <DialogContent className="flex max-h-[90dvh] w-[calc(100vw-2rem)] max-w-4xl flex-col gap-0 overflow-hidden p-0 sm:max-w-4xl sm:p-0">
                    <DialogHeader className="border-b px-4 py-4 pr-12 sm:px-6">
                        <DialogTitle className="flex items-center gap-2">
                            <History className="h-5 w-5" />
                            Canjes de cupones
                        </DialogTitle>
                        <DialogDescription>
                            Revisa qué usuarios han canjeado cupones y hasta
                            cuándo tienen suscripción vigente.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="flex min-h-0 flex-1 flex-col">
                        <div className="flex flex-col gap-3 border-b px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                            <div className="relative w-full sm:max-w-xs">
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={redemptionSearch}
                                    onChange={(event) =>
                                        setRedemptionSearch(event.target.value)
                                    }
                                    placeholder="Buscar por usuario o cupón"
                                    className="pl-9"
                                    autoComplete="off"
                                />
                            </div>
                            <span className="text-xs text-muted-foreground">
                                {redemptionsMeta.total}{' '}
                                {redemptionsMeta.total === 1
                                    ? 'canje'
                                    : 'canjes'}
                            </span>
                        </div>

                        <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6">
                            {redemptionsLoading ? (
                                <div className="space-y-3">
                                    {Array.from({ length: 5 }).map(
                                        (_, index) => (
                                            <div
                                                key={index}
                                                className="h-16 animate-pulse rounded-lg bg-muted"
                                            />
                                        ),
                                    )}
                                </div>
                            ) : redemptionsError ? (
                                <div className="rounded-lg border border-destructive/30 bg-destructive/5 p-6 text-center">
                                    <p className="text-sm text-destructive">
                                        {redemptionsError}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="mt-3"
                                        onClick={() =>
                                            setRedemptionsReload(
                                                (value) => value + 1,
                                            )
                                        }
                                    >
                                        <RefreshCw className="mr-1 h-4 w-4" />
                                        Reintentar
                                    </Button>
                                </div>
                            ) : redemptions.length === 0 ? (
                                <div className="rounded-lg border border-dashed py-10 text-center">
                                    <History className="mx-auto mb-2 h-8 w-8 text-muted-foreground" />
                                    <p className="text-sm font-medium">
                                        Todavía no hay canjes
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Cuando un usuario canjee un cupón
                                        aparecerá aquí.
                                    </p>
                                </div>
                            ) : (
                                <>
                                    <div className="hidden overflow-x-auto rounded-md border md:block">
                                        <table className="w-full min-w-[720px] text-sm">
                                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                                <tr>
                                                    <th className="px-3 py-2 font-medium">
                                                        Usuario
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Cupón
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Días
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Canjeado
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Vence
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {redemptions.map(
                                                    (redemption) => (
                                                        <tr
                                                            key={redemption.id}
                                                            className="border-t align-top"
                                                        >
                                                            <td className="px-3 py-3">
                                                                <div className="font-medium">
                                                                    {
                                                                        redemption.user_name
                                                                    }
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    {
                                                                        redemption.user_email
                                                                    }
                                                                </div>
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                <span className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs">
                                                                    {
                                                                        redemption.coupon_code
                                                                    }
                                                                </span>
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                {formatDays(
                                                                    redemption.days,
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-3 text-muted-foreground">
                                                                {formatRedemptionDate(
                                                                    redemption.redeemed_at,
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                {redemption.subscription_expires_at ? (
                                                                    <span className="font-medium">
                                                                        {formatSubscriptionDate(
                                                                            redemption.subscription_expires_at,
                                                                        )}
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-muted-foreground">
                                                                        {formatSubscriptionDate(
                                                                            null,
                                                                        )}
                                                                    </span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>

                                    <div className="space-y-3 md:hidden">
                                        {redemptions.map((redemption) => (
                                            <div
                                                key={redemption.id}
                                                className="rounded-lg border p-3"
                                            >
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0">
                                                        <p className="truncate text-sm font-medium">
                                                            {
                                                                redemption.user_name
                                                            }
                                                        </p>
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {
                                                                redemption.user_email
                                                            }
                                                        </p>
                                                    </div>
                                                    <span className="shrink-0 rounded bg-muted px-1.5 py-0.5 font-mono text-xs">
                                                        {redemption.coupon_code}
                                                    </span>
                                                </div>
                                                <dl className="mt-3 grid grid-cols-2 gap-2 text-xs">
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            Días otorgados
                                                        </dt>
                                                        <dd className="font-medium">
                                                            {formatDays(
                                                                redemption.days,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            Canjeado
                                                        </dt>
                                                        <dd className="font-medium">
                                                            {formatRedemptionDate(
                                                                redemption.redeemed_at,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div className="col-span-2">
                                                        <dt className="text-muted-foreground">
                                                            Suscripción vigente
                                                            hasta
                                                        </dt>
                                                        <dd className="font-medium">
                                                            {formatSubscriptionDate(
                                                                redemption.subscription_expires_at,
                                                            )}
                                                        </dd>
                                                    </div>
                                                </dl>
                                            </div>
                                        ))}
                                    </div>
                                </>
                            )}
                        </div>

                        <div className="flex flex-col gap-3 border-t px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                            <span className="text-xs text-muted-foreground">
                                Mostrando {redemptions.length} de{' '}
                                {redemptionsMeta.total} canjes
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        redemptionsLoading ||
                                        redemptionsPage <= 1
                                    }
                                    onClick={() =>
                                        goToRedemptionsPage(redemptionsPage - 1)
                                    }
                                >
                                    <ChevronLeft className="mr-1 h-4 w-4" />
                                    Anterior
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        redemptionsLoading ||
                                        redemptionsPage >=
                                            redemptionsMeta.last_page
                                    }
                                    onClick={() =>
                                        goToRedemptionsPage(redemptionsPage + 1)
                                    }
                                >
                                    Siguiente
                                    <ChevronRight className="ml-1 h-4 w-4" />
                                </Button>
                            </div>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
