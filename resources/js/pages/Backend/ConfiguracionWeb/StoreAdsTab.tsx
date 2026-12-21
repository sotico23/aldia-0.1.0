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
type Package = { id: number; days: number; price: number; is_active: boolean };
type Result = {
    stores: {
        data: Shop[];
        current_page: number;
        last_page: number;
        total: number;
    };
    occupied: number;
    requests?: AdRequest[];
    packages?: Package[];
};
type AdRequest = {
    id: number;
    days: number;
    price: number;
    note: string | null;
    created_at: string;
    store: { id: number; title: string; slug: string; active: boolean };
    requester: { name: string | null; email: string | null };
};
export default function StoreAdsTab() {
    const [data, setData] = useState<Result>();
    const [days, setDays] = useState<Record<number, number>>({});
    const [packageEdits, setPackageEdits] = useState<Record<number, Package>>({});
    const [newPackage, setNewPackage] = useState({ days: '', price: '', is_active: false });
    const [query, setQuery] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [version, setVersion] = useState(0);
    const [error, setError] = useState(false);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(true);
    const requests = data?.requests ?? [];
    const packages = data?.packages ?? [];
    const activePackages = packages.filter((packageOption) => packageOption.is_active);
    useEffect(() => {
        const abort = new AbortController();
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
            setLoading(true);
            setError(false);
            setVersion((v) => v + 1);
        }
    }
    async function review(request: AdRequest, status: 'approved' | 'rejected') {
        if (busy) return;
        setBusy(true);
        try {
            await axios.patch(
                `/configuracion-web/anuncios/solicitudes/${request.id}`,
                { status },
            );
            toast.success(
                status === 'approved'
                    ? 'Solicitud aprobada y anuncio activado'
                    : 'Solicitud rechazada',
            );
        } catch (e) {
            toast.error(
                axios.isAxiosError(e)
                    ? (e.response?.data?.message ??
                          'No se pudo revisar la solicitud')
                    : 'Error al guardar',
            );
        } finally {
            setBusy(false);
            setVersion((v) => v + 1);
        }
    }
    async function savePackage(packageOption: Package) {
        if (busy) return;
        const values = packageEdits[packageOption.id] ?? packageOption;
        setBusy(true);
        try {
            await axios.put(
                `/configuracion-web/anuncios/plazos/${packageOption.id}`,
                values,
            );
            toast.success('Plazo y precio actualizados');
        } catch (e) {
            toast.error(
                axios.isAxiosError(e)
                    ? (e.response?.data?.message ?? 'No se pudo guardar el plazo')
                    : 'Error al guardar',
            );
        } finally {
            setBusy(false);
            setLoading(true);
            setError(false);
            setVersion((v) => v + 1);
        }
    }
    async function addPackage(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;
        setBusy(true);
        try {
            await axios.post('/configuracion-web/anuncios/plazos', {
                days: Number(newPackage.days),
                price: Number(newPackage.price),
                is_active: newPackage.is_active,
            });
            toast.success('Nuevo plazo agregado');
            setNewPackage({ days: '', price: '', is_active: false });
        } catch (e) {
            toast.error(
                axios.isAxiosError(e)
                    ? (e.response?.data?.message ?? 'No se pudo agregar el plazo')
                    : 'Error al guardar',
            );
        } finally {
            setBusy(false);
            setLoading(true);
            setError(false);
            setVersion((v) => v + 1);
        }
    }
    async function removePackage(packageOption: Package) {
        if (busy || !window.confirm(`¿Eliminar el plazo de ${packageOption.days} días?`)) return;
        setBusy(true);
        try {
            await axios.delete(`/configuracion-web/anuncios/plazos/${packageOption.id}`);
            toast.success('Plazo eliminado');
        } catch (e) {
            toast.error(
                axios.isAxiosError(e)
                    ? (e.response?.data?.message ?? 'No se pudo eliminar el plazo')
                    : 'Error al eliminar',
            );
        } finally {
            setBusy(false);
            setLoading(true);
            setError(false);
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
                Configura los plazos y precios que verá el dueño al solicitar
                publicidad. Solo los plazos publicados aparecen en su formulario.
            </p>
            <section className="space-y-4 rounded-xl border p-4">
                <header>
                    <h3 className="font-bold">Plazos y precios</h3>
                    <p className="text-sm text-muted-foreground">
                        Puedes cambiar los días, el precio o la disponibilidad. El precio se guarda en CLP.
                    </p>
                </header>
                <div className="space-y-3">
                    {packages.map((packageOption) => {
                        const values = packageEdits[packageOption.id] ?? packageOption;
                        return (
                            <div
                                key={packageOption.id}
                                className="grid min-w-0 gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_auto_auto] sm:items-end"
                            >
                                <label className="space-y-1 text-sm font-medium">
                                    Días
                                    <Input
                                        type="number"
                                        min={1}
                                        max={365}
                                        value={values.days}
                                        onChange={(event) => setPackageEdits({
                                            ...packageEdits,
                                            [packageOption.id]: { ...values, days: Number(event.target.value) },
                                        })}
                                    />
                                </label>
                                <label className="space-y-1 text-sm font-medium">
                                    Precio (CLP)
                                    <Input
                                        type="number"
                                        min={0}
                                        step={1}
                                        value={values.price}
                                        onChange={(event) => setPackageEdits({
                                            ...packageEdits,
                                            [packageOption.id]: { ...values, price: Number(event.target.value) },
                                        })}
                                    />
                                </label>
                                <label className="flex min-h-10 items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={values.is_active}
                                        onChange={(event) => setPackageEdits({
                                            ...packageEdits,
                                            [packageOption.id]: { ...values, is_active: event.target.checked },
                                        })}
                                    />
                                    Publicado
                                </label>
                                <div className="flex gap-2">
                                    <Button type="button" disabled={busy} onClick={() => savePackage(packageOption)}>
                                        Guardar
                                    </Button>
                                    <Button type="button" variant="outline" disabled={busy} onClick={() => removePackage(packageOption)}>
                                        Eliminar
                                    </Button>
                                </div>
                            </div>
                        );
                    })}
                </div>
                <form onSubmit={addPackage} className="grid gap-3 rounded-lg bg-muted/50 p-3 sm:grid-cols-[1fr_1fr_auto_auto] sm:items-end">
                    <label className="space-y-1 text-sm font-medium">
                        Nuevo plazo (días)
                        <Input required type="number" min={1} max={365} value={newPackage.days} onChange={(event) => setNewPackage({ ...newPackage, days: event.target.value })} />
                    </label>
                    <label className="space-y-1 text-sm font-medium">
                        Precio (CLP)
                        <Input required type="number" min={0} step={1} value={newPackage.price} onChange={(event) => setNewPackage({ ...newPackage, price: event.target.value })} />
                    </label>
                    <label className="flex min-h-10 items-center gap-2 text-sm">
                        <input type="checkbox" checked={newPackage.is_active} onChange={(event) => setNewPackage({ ...newPackage, is_active: event.target.checked })} />
                        Publicar
                    </label>
                    <Button type="submit" disabled={busy}>Agregar plazo</Button>
                </form>
            </section>
            <form
                className="flex flex-wrap gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    setLoading(true);
                    setError(false);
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
                        setLoading(true);
                        setError(false);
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
                        {requests.length > 0 && (
                            <section className="space-y-3 rounded-xl border border-amber-300 bg-amber-50/60 p-4 dark:bg-amber-950/20">
                                <header>
                                    <h3 className="font-bold">
                                        Solicitudes pendientes (
                                        {requests.length})
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        Aprueba para activar la promoción por el
                                        plazo solicitado o rechaza la solicitud.
                                    </p>
                                </header>
                                <div className="divide-y divide-amber-200">
                                    {requests.map((request) => (
                                        <article
                                            key={request.id}
                                            className="flex flex-wrap items-center justify-between gap-3 py-3"
                                        >
                                            <div className="min-w-0 flex-1 basis-56">
                                                <p className="font-semibold">
                                                    {request.store.title} ·{' '}
                                                    {request.days}{' '}
                                                    {request.days === 1
                                                        ? 'día'
                                                        : 'días'}
                                                    {' · $'}
                                                    {new Intl.NumberFormat('es-CL').format(request.price)}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {request.requester.name ||
                                                        'Usuario'}
                                                    {request.requester.email
                                                        ? ` · ${request.requester.email}`
                                                        : ''}
                                                </p>
                                                {request.note && (
                                                    <p className="mt-1 text-sm">
                                                        {request.note}
                                                    </p>
                                                )}
                                                {!request.store.active && (
                                                    <p className="mt-1 text-sm text-destructive">
                                                        La tienda está inactiva.
                                                    </p>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    disabled={
                                                        busy ||
                                                        !request.store.active
                                                    }
                                                    onClick={() =>
                                                        review(
                                                            request,
                                                            'approved',
                                                        )
                                                    }
                                                >
                                                    Aprobar y anunciar
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        review(
                                                            request,
                                                            'rejected',
                                                        )
                                                    }
                                                >
                                                    Rechazar
                                                </Button>
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            </section>
                        )}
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
                                        {s.active && activePackages.length > 0 && (
                                            <>
                                                <select
                                                    aria-label={
                                                        'Duración para ' +
                                                        s.title
                                                    }
                                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                                    value={days[s.id] ?? activePackages[0].days}
                                                    onChange={(e) =>
                                                        setDays({
                                                            ...days,
                                                            [s.id]: Number(
                                                                e.target.value,
                                                            ),
                                                        })
                                                    }
                                                >
                                                    {activePackages.map((option) => (
                                                        <option
                                                            key={option.id}
                                                            value={option.days}
                                                        >
                                                            {option.days}{' '}
                                                            {option.days === 1
                                                                ? 'día'
                                                                : 'días'}{' '}
                                                            · ${new Intl.NumberFormat('es-CL').format(option.price)}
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
                                                            days[s.id] ?? activePackages[0].days,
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
                                    onClick={() => {
                                        setLoading(true);
                                        setError(false);
                                        setPage(page - 1);
                                    }}
                                >
                                    Anterior
                                </Button>
                                {page} / {data.stores.last_page}
                                <Button
                                    variant="outline"
                                    disabled={page >= data.stores.last_page}
                                    onClick={() => {
                                        setLoading(true);
                                        setError(false);
                                        setPage(page + 1);
                                    }}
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
