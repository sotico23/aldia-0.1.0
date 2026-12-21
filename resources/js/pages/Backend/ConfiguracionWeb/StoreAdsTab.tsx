import axios from 'axios';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show } from '@/routes/marketplace';

type Shop = {
    id: number;
    title: string;
    slug: string;
    active: boolean;
    expires: string | null;
};
type Result = {
    stores: {
        data: Shop[];
        current_page: number;
        last_page: number;
        total: number;
    };
    occupied: number;
};
export default function StoreAdsTab() {
    const [data, setData] = useState<Result>();
    const [days, setDays] = useState<Record<number, number>>({});
    const [query, setQuery] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [version, setVersion] = useState(0);
    const [error, setError] = useState(false);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(true);
    useEffect(() => {
        const abort = new AbortController();
        setLoading(true);
        setError(false);
        axios
            .get<Result>('/configuracion-web/anuncios', {
                params: { search, page },
                signal: abort.signal,
            })
            .then((response) => {
                if (!abort.signal.aborted) setData(response.data);
            })
            .catch(() => {
                if (!abort.signal.aborted) setError(true);
            })
            .finally(() => {
                if (!abort.signal.aborted) setLoading(false);
            });
        return () => abort.abort();
    }, [search, page, version]);
    async function change(shop: Shop, duration: number) {
        if (busy) return;
        if (
            !duration &&
            !window.confirm('¿Retirar el anuncio de ' + shop.title + '?')
        )
            return;
        setBusy(true);
        try {
            await axios.patch(`/configuracion-web/anuncios/${shop.id}`, {
                days: duration,
            });
            toast.success(
                duration ? 'Anuncio actualizado' : 'Anuncio retirado',
            );
        } catch (e) {
            toast.error(
                axios.isAxiosError(e)
                    ? (e.response?.data?.message ??
                          'No se pudo actualizar el anuncio')
                    : 'Error al guardar',
            );
        } finally {
            setBusy(false);
            setVersion((v) => v + 1);
        }
    }
    return (
        <section className="min-w-0 space-y-4 rounded-2xl border bg-card p-4 sm:p-6">
            <header className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-xl font-bold">Anuncios de tiendas</h2>
                {data && (
                    <span className="rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-900">
                        {data.occupied} de 4 espacios ocupados
                    </span>
                )}
            </header>
            <p className="max-w-3xl text-sm text-muted-foreground">
                Cada anuncio aparece sobre el ranking de ventas. La duración
                empieza al confirmar y reemplaza el plazo anterior. Solo se
                muestran tiendas activas.
            </p>
            <form
                className="flex flex-wrap gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    setSearch(query.trim());
                    setPage(1);
                    setVersion((v) => v + 1);
                }}
            >
                <Input
                    className="min-w-0 flex-1 basis-48"
                    placeholder="Buscar por tienda o dirección web"
                    aria-label="Buscar tiendas"
                    value={query}
                    maxLength={100}
                    onChange={(e) => setQuery(e.target.value)}
                />
                <Button>Buscar</Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        setQuery('');
                        setSearch('');
                        setPage(1);
                        setVersion((v) => v + 1);
                    }}
                >
                    Ver todas
                </Button>
            </form>
            {loading ? (
                <div
                    className="h-28 animate-pulse rounded-xl bg-muted"
                    aria-label="Cargando tiendas"
                />
            ) : error ? (
                <p role="alert">
                    No se pudieron cargar las tiendas. Pulsa Buscar para
                    reintentar.
                </p>
            ) : (
                data && (
                    <>
                        <p className="text-sm text-muted-foreground">
                            {data.stores.total} tiendas encontradas
                        </p>
                        <div className="divide-y">
                            {data.stores.data.map((s) => (
                                <div
                                    key={s.id}
                                    className="flex flex-wrap items-center justify-between gap-3 py-4"
                                >
                                    <div className="min-w-0 flex-1 basis-48 [overflow-wrap:anywhere]">
                                        {s.active ? (
                                            <a
                                                className="font-semibold hover:underline"
                                                href={show.url(s.slug)}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {s.title}
                                            </a>
                                        ) : (
                                            <strong>
                                                {s.title} · Inactiva
                                            </strong>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            /{s.slug}
                                        </p>
                                        {s.expires && (
                                            <p className="mt-1 text-sm font-medium text-emerald-700 dark:text-emerald-400">
                                                Hasta{' '}
                                                {new Date(
                                                    s.expires,
                                                ).toLocaleString('es-CL', {
                                                    dateStyle: 'medium',
                                                    timeStyle: 'short',
                                                    timeZone:
                                                        'America/Santiago',
                                                })}{' '}
                                                (Santiago)
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {s.active && (
                                            <>
                                                <select
                                                    aria-label={
                                                        'Duración para ' +
                                                        s.title
                                                    }
                                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                                    value={days[s.id] ?? 1}
                                                    onChange={(e) =>
                                                        setDays({
                                                            ...days,
                                                            [s.id]: Number(
                                                                e.target.value,
                                                            ),
                                                        })
                                                    }
                                                >
                                                    {[1, 3, 5, 7].map((n) => (
                                                        <option
                                                            key={n}
                                                            value={n}
                                                        >
                                                            {n}{' '}
                                                            {n === 1
                                                                ? 'día'
                                                                : 'días'}
                                                        </option>
                                                    ))}
                                                </select>
                                                <Button
                                                    disabled={
                                                        busy ||
                                                        (!s.expires &&
                                                            data.occupied >= 4)
                                                    }
                                                    onClick={() =>
                                                        change(
                                                            s,
                                                            days[s.id] ?? 1,
                                                        )
                                                    }
                                                >
                                                    {s.expires
                                                        ? 'Cambiar plazo'
                                                        : 'Anunciar'}
                                                </Button>
                                            </>
                                        )}
                                        {s.expires && (
                                            <Button
                                                variant="outline"
                                                disabled={busy}
                                                onClick={() => change(s, 0)}
                                            >
                                                Retirar
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                        {data.stores.last_page > 1 && (
                            <div className="flex flex-wrap items-center justify-center gap-3">
                                <Button
                                    variant="outline"
                                    disabled={page === 1}
                                    onClick={() => setPage(page - 1)}
                                >
                                    Anterior
                                </Button>
                                {page} / {data.stores.last_page}
                                <Button
                                    variant="outline"
                                    disabled={page >= data.stores.last_page}
                                    onClick={() => setPage(page + 1)}
                                >
                                    Siguiente
                                </Button>
                            </div>
                        )}
                    </>
                )
            )}
        </section>
    );
}
