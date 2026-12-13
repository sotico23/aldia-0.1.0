import { useCallback, useEffect, useState } from 'react';
import {
    index,
    update,
} from '@/actions/App/Http/Controllers/Backend/DriverPayoutController';
import { Button } from '@/components/ui/button';
import { useCountry } from '@/hooks/use-country';

type Status = 'pending' | 'paid' | 'rejected';
type Payout = {
    id: number;
    owner_id: number;
    driver_name: string;
    freelancer: boolean;
    amount: number;
    status: Status;
    method: { label: string; type: string; details: Record<string, string> };
    note: string | null;
    created_at: string;
    items: {
        id: number;
        order_number: string;
        store_name: string;
        origin: string | null;
        amount: number;
    }[];
};
type Page = { data: Payout[]; current_page: number; last_page: number };

const statusLabels: Record<Status, string> = {
    pending: 'Pendiente',
    paid: 'Pagada',
    rejected: 'Rechazada',
};
const methodLabels: Record<string, string> = {
    cash: 'Efectivo',
    bank: 'Transferencia bancaria',
    binance_pay: 'Binance Pay',
};
const detailLabels: Record<string, string> = {
    holder: 'Titular',
    tax_id: 'RUT',
    bank: 'Banco',
    account_type: 'Tipo de cuenta',
    account_number: 'Número de cuenta',
    pay_id: 'ID de Binance Pay',
};

export default function DriverPayoutsTab() {
    const { locale, timezone } = useCountry();
    const currency = new Intl.NumberFormat(locale, {
        style: 'currency',
        currency: 'CLP',
    });
    const date = new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    });
    const [page, setPage] = useState<Page | null>(null);
    const [canResolve, setCanResolve] = useState(false);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const load = useCallback(async (number = 1) => {
        setLoading(true);
        setError('');
        try {
            const response = await fetch(
                index.url({ query: { page: number } }),
                {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                },
            );
            if (!response.ok) throw new Error();
            const data: { payouts: Page; can_resolve: boolean } =
                await response.json();
            setPage(data.payouts);
            setCanResolve(data.can_resolve);
        } catch {
            setError('No se pudieron cargar las solicitudes.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    return (
        <section className="min-w-0 space-y-4 rounded-lg border bg-card p-3 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">Solicitudes de pago</h2>
                <Button
                    variant="outline"
                    disabled={loading}
                    onClick={() => void load(page?.current_page)}
                >
                    Actualizar
                </Button>
            </div>
            {loading && <p role="status">Cargando solicitudes…</p>}
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
            {!loading && !error && page?.data.length === 0 && (
                <p>No hay solicitudes de pago.</p>
            )}
            {page?.data.map((payout) => (
                <article
                    key={payout.id}
                    className="min-w-0 space-y-3 rounded-md border p-3 [overflow-wrap:anywhere]"
                >
                    <div className="flex flex-wrap justify-between gap-x-4 gap-y-1">
                        <h3 className="font-semibold">
                            #{payout.id} · {payout.driver_name}
                        </h3>
                        <span className="font-semibold">
                            {currency.format(payout.amount)} ·{' '}
                            {statusLabels[payout.status]}
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {payout.freelancer ? 'Freelancer' : 'Contratado'} ·
                        Comercio #{payout.owner_id} ·{' '}
                        {date.format(new Date(payout.created_at))}
                    </p>
                    <details className="space-y-3">
                        <summary className="cursor-pointer font-medium">
                            Ver datos de pago y pedidos
                        </summary>
                        <p>
                            {methodLabels[payout.method.type]} ·{' '}
                            {payout.method.label}
                        </p>
                        <dl className="grid gap-2 text-sm sm:grid-cols-2">
                            {Object.entries(payout.method.details).map(
                                ([key, value]) => (
                                    <div key={key} className="min-w-0">
                                        <dt className="text-muted-foreground">
                                            {detailLabels[key] ?? key}
                                        </dt>
                                        <dd>{value}</dd>
                                    </div>
                                ),
                            )}
                        </dl>
                        <ul className="space-y-2 text-sm">
                            {payout.items.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap justify-between gap-x-3 rounded border p-2"
                                >
                                    <span>
                                        {item.store_name} · {item.order_number}
                                        {item.origin?.includes('pool')
                                            ? ' · Pool'
                                            : ''}
                                    </span>
                                    <span>{currency.format(item.amount)}</span>
                                </li>
                            ))}
                        </ul>
                    </details>
                    {payout.note && <p className="text-sm">{payout.note}</p>}
                    {canResolve && payout.status === 'pending' && (
                        <ResolveForm
                            payoutId={payout.id}
                            onResolved={() => load(page.current_page)}
                        />
                    )}
                </article>
            ))}
            {page && page.last_page > 1 && (
                <nav
                    aria-label="Páginas de solicitudes"
                    className="flex flex-wrap items-center gap-3"
                >
                    <Button
                        variant="outline"
                        disabled={loading || page.current_page === 1}
                        onClick={() => void load(page.current_page - 1)}
                    >
                        Anterior
                    </Button>
                    <span>
                        {page.current_page} de {page.last_page}
                    </span>
                    <Button
                        variant="outline"
                        disabled={
                            loading || page.current_page === page.last_page
                        }
                        onClick={() => void load(page.current_page + 1)}
                    >
                        Siguiente
                    </Button>
                </nav>
            )}
        </section>
    );
}

function ResolveForm({
    payoutId,
    onResolved,
}: {
    payoutId: number;
    onResolved: () => Promise<void>;
}) {
    const [status, setStatus] = useState<'paid' | 'rejected' | null>(null);
    const [note, setNote] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');

    if (!status)
        return (
            <div className="flex flex-wrap gap-2">
                <Button size="sm" onClick={() => setStatus('paid')}>
                    Marcar como pagada
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setStatus('rejected')}
                >
                    Rechazar
                </Button>
            </div>
        );

    return (
        <form
            className="space-y-2 border-t pt-3"
            onSubmit={async (event) => {
                event.preventDefault();
                setSending(true);
                setError('');
                try {
                    const response = await fetch(update.url(payoutId), {
                        method: 'PATCH',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN':
                                document.querySelector<HTMLMetaElement>(
                                    'meta[name="csrf-token"]',
                                )?.content ?? '',
                        },
                        body: JSON.stringify({ status, note }),
                    });
                    if (!response.ok) {
                        const failure = await response.json().catch(() => null);
                        throw new Error(
                            failure?.message ?? 'No se pudo guardar.',
                        );
                    }
                    await onResolved();
                } catch (failure) {
                    setError(
                        failure instanceof Error
                            ? failure.message
                            : 'No se pudo guardar.',
                    );
                } finally {
                    setSending(false);
                }
            }}
        >
            <label className="block text-sm font-medium">
                {status === 'paid'
                    ? 'Referencia del pago ya realizado'
                    : 'Motivo del rechazo'}
                <textarea
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                    required
                    maxLength={300}
                    className="mt-1 w-full rounded-md border bg-background p-2 text-sm"
                    rows={2}
                />
            </label>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    size="sm"
                    disabled={sending || !note.trim()}
                >
                    {status === 'paid'
                        ? 'Confirmar pago manual'
                        : 'Confirmar rechazo'}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={sending}
                    onClick={() => {
                        setStatus(null);
                        setNote('');
                        setError('');
                    }}
                >
                    Cancelar
                </Button>
            </div>
        </form>
    );
}
