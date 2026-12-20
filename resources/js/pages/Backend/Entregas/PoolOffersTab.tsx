import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/entregas';
import { destroy, resend, update } from '@/routes/entregas/pool';
import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';

type Offer = {
    id: number;
    numero: string;
    venta: string | null;
    cliente: string | null;
    direccion: string | null;
    notas: string | null;
    estado: string;
    directa: boolean;
    editable: boolean;
    repartidor: string | null;
    pago: number;
    variable: boolean;
    publicada: string | null;
    aceptada: string | null;
    visible: string | null;
    reenvios: number;
    items: { nombre: string; cantidad: number }[];
};
export type PoolPage = {
    data: Offer[];
    total: number;
    current_page: number;
    last_page: number;
};
const money = new Intl.NumberFormat('es-CL', {
    style: 'currency',
    currency: 'CLP',
});
const date = (value: string | null) =>
    value
        ? new Date(value).toLocaleString('es-CL', {
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : '—';
const labels = {
    edit: 'Editar oferta',
    remove: 'Retirar del pool',
    resend: 'Reenviar con mejor precio',
};
type Mode = keyof typeof labels;

export default function PoolOffersTab({
    page,
    create,
    canEdit,
    canDelete,
}: {
    page: PoolPage;
    create?: () => void;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const { url } = usePage();
    const query =
        new URL(url, 'https://localhost').searchParams.get('pool_search') ?? '';
    const [search, setSearch] = useState(query);
    const [selection, setSelection] = useState<{
        offer: Offer;
        mode: Mode;
    } | null>(null);
    const form = useForm({ direccion: '', notas: '', ganancia_repartidor: '' });
    function visit(n: number, term = query) {
        router.get(
            index.url(),
            { tab: 'pool', pool_page: n, pool_search: term },
            {
                only: ['pool_offers'],
                preserveState: true,
                preserveScroll: true,
            },
        );
    }
    function open(offer: Offer, mode: Mode) {
        form.clearErrors();
        form.setData({
            direccion: offer.direccion ?? '',
            notas: offer.notas ?? '',
            ganancia_repartidor: '',
        });
        setSelection({ offer, mode });
    }
    function save() {
        if (!selection || form.processing) return;
        const { mode, offer } = selection;
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setSelection(null);
                toast.success(
                    mode === 'resend'
                        ? 'Oferta reenviada'
                        : mode === 'edit'
                          ? 'Oferta actualizada'
                          : 'Oferta retirada',
                );
            },
        };
        if (mode === 'edit') form.patch(update.url(offer.id), options);
        else if (mode === 'remove') form.delete(destroy.url(offer.id), options);
        else form.post(resend.url(offer.id), options);
    }
    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <form
                    className="flex w-full max-w-lg min-w-0 gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit(1, search.trim());
                    }}
                >
                    <Input
                        aria-label="Buscar ofertas"
                        placeholder="Venta, pedido, cliente o repartidor"
                        value={search}
                        maxLength={120}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <Button variant="outline">Buscar</Button>
                </form>
                {create && <Button onClick={create}>Nueva oferta</Button>}
            </div>
            {!page.data.length && (
                <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                    No hay ofertas ni asignaciones para mostrar.
                </p>
            )}
            {page.data.map((o) => (
                <article
                    key={o.id}
                    className="min-w-0 rounded-xl border bg-card p-3 [overflow-wrap:anywhere] shadow-sm sm:p-4"
                >
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr]">
                        <div className="min-w-0 sm:col-span-2 lg:col-span-1">
                            <h3 className="font-semibold">
                                {o.venta || o.numero} ·{' '}
                                {o.cliente || 'Sin cliente'}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {o.directa
                                    ? 'Asignación directa'
                                    : 'Pool · ' + date(o.publicada)}{' '}
                                {o.reenvios > 0 && ' · Reenvíos ' + o.reenvios}
                            </p>
                        </div>
                        <div>
                            <span
                                className={
                                    o.estado === 'En espera'
                                        ? 'rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-900'
                                        : 'rounded-full bg-secondary px-3 py-1 text-xs font-semibold'
                                }
                            >
                                {o.estado}
                            </span>
                            <p className="mt-1 text-sm">{o.repartidor}</p>
                            {o.estado === 'En pausa' && (
                                <small>
                                    Disponible desde {date(o.visible)}
                                </small>
                            )}
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                {o.variable
                                    ? 'Base para comisión'
                                    : 'Pago al repartidor'}
                            </p>
                            <strong>{money.format(o.pago)}</strong>
                        </div>
                    </div>
                    <details className="mt-3 text-sm">
                        <summary className="cursor-pointer font-medium text-primary">
                            Ver detalle
                        </summary>
                        <p>
                            {o.numero} · {o.direccion || 'Sin dirección'}
                        </p>
                        <p>{o.notas}</p>
                        {o.aceptada && (
                            <p>
                                {o.directa ? 'Asignación' : 'Aceptación'} ·{' '}
                                {date(o.aceptada)}
                            </p>
                        )}
                        <ul>
                            {o.items.map((item, i) => (
                                <li key={i}>
                                    {item.cantidad} × {item.nombre}
                                </li>
                            ))}
                        </ul>
                    </details>
                    {o.editable && (canEdit || canDelete) && (
                        <div className="mt-3 grid grid-cols-1 gap-2 sm:flex sm:flex-wrap [&>button]:h-auto [&>button]:min-h-10 [&>button]:whitespace-normal">
                            {canEdit && (
                                <>
                                    <Button
                                        size="sm"
                                        onClick={() => open(o, 'resend')}
                                    >
                                        {labels.resend}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => open(o, 'edit')}
                                    >
                                        Editar
                                    </Button>
                                </>
                            )}
                            {canDelete && o.estado !== 'Retirada' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="text-destructive"
                                    onClick={() => open(o, 'remove')}
                                >
                                    Retirar
                                </Button>
                            )}
                        </div>
                    )}
                </article>
            ))}
            {page.last_page > 1 && (
                <div className="flex flex-wrap items-center justify-center gap-2">
                    <Button
                        variant="outline"
                        disabled={page.current_page <= 1}
                        onClick={() => visit(page.current_page - 1)}
                    >
                        Anterior
                    </Button>
                    {page.current_page} / {page.last_page}
                    <Button
                        variant="outline"
                        disabled={page.current_page >= page.last_page}
                        onClick={() => visit(page.current_page + 1)}
                    >
                        Siguiente
                    </Button>
                </div>
            )}
            <Dialog
                open={!!selection}
                onOpenChange={(v) => {
                    if (!v && !form.processing) setSelection(null);
                }}
            >
                {selection && (
                    <DialogContent>
                        <DialogTitle className="pr-8">
                            {labels[selection.mode]}
                        </DialogTitle>
                        <form
                            className="space-y-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                save();
                            }}
                        >
                            <p>
                                {selection.offer.numero} ·{' '}
                                {selection.offer.cliente}
                            </p>
                            {selection.mode === 'remove' ? (
                                <p>
                                    La oferta dejará de estar disponible para
                                    los repartidores. Se conservarán la venta y
                                    el historial.
                                </p>
                            ) : selection.mode === 'edit' ? (
                                <>
                                    <label className="block">
                                        Dirección
                                        <Input
                                            required
                                            maxLength={255}
                                            value={form.data.direccion}
                                            onChange={(e) =>
                                                form.setData(
                                                    'direccion',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="block">
                                        Notas
                                        <Input
                                            maxLength={1000}
                                            value={form.data.notas}
                                            onChange={(e) =>
                                                form.setData(
                                                    'notas',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </>
                            ) : (
                                <>
                                    <label className="block">
                                        Nuevo pago fijo en pesos
                                        <Input
                                            type="number"
                                            required
                                            min={selection.offer.pago + 1}
                                            max={99999999}
                                            value={
                                                form.data.ganancia_repartidor
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'ganancia_repartidor',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <p className="text-sm">
                                        Debe superar{' '}
                                        {money.format(selection.offer.pago)}. La
                                        oferta volverá al inicio del pool sin
                                        cambiar el cobro al cliente.
                                    </p>
                                </>
                            )}
                            {Object.values(form.errors).map((error) => (
                                <p
                                    key={error}
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {error}
                                </p>
                            ))}
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() => setSelection(null)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    disabled={form.processing}
                                    variant={
                                        selection.mode === 'remove'
                                            ? 'destructive'
                                            : 'default'
                                    }
                                >
                                    {selection.mode === 'edit'
                                        ? 'Guardar'
                                        : labels[selection.mode]}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                )}
            </Dialog>
        </section>
    );
}
