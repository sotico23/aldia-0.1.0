import { router, useForm } from '@inertiajs/react';
import { CalendarDays, Pencil, Plus, Ticket, Trash2 } from 'lucide-react';
import { useState } from 'react';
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
    const { data, setData, post, put, processing, errors, reset, clearErrors } =
        useForm<CouponFormData>(emptyCoupon);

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
        </>
    );
}
