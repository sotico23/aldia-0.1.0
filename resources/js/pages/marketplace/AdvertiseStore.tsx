import { Head, Link, useForm } from '@inertiajs/react';
import { Megaphone, Store } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';

type StoreInfo = {
    id: number;
    title: string;
    slug: string;
    is_active: boolean;
} | null;

type AdRequest = {
    id: number;
    days: number;
    price: number;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
    created_at: string | null;
} | null;
type AdPackage = { id: number; days: number; price: number };

const statuses = {
    pending: 'Pendiente de revisión',
    approved: 'Aprobada',
    rejected: 'Rechazada',
};

export default function AdvertiseStore({
    store,
    latestRequest,
    activeAdExpiresAt,
    packages,
    canRequest,
}: {
    store: StoreInfo;
    latestRequest: AdRequest;
    activeAdExpiresAt: string | null;
    packages: AdPackage[];
    canRequest: boolean;
}) {
    const { data, setData, post, processing, errors } = useForm({
        package_id: packages[0]?.id.toString() ?? '',
        note: '',
    });
    const selectedPackage = packages.find(
        (packageOption) => packageOption.id.toString() === data.package_id,
    );
    const money = (amount: number) =>
        new Intl.NumberFormat('es-CL', {
            style: 'currency',
            currency: 'CLP',
            maximumFractionDigits: 0,
        }).format(amount);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Anunciar mi tienda', href: '/marketplace/anunciar' },
            ]}
        >
            <Head title="Anunciar mi tienda" />
            <main className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-6">
                <header className="flex items-start gap-3">
                    <div className="rounded-xl bg-amber-100 p-3 text-amber-800">
                        <Megaphone className="size-6" />
                    </div>
                    <div>
                        <h1 className="text-2xl font-bold">
                            Anuncia tu tienda
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Solicita aparecer como tienda patrocinada en el
                            Marketplace.
                        </p>
                    </div>
                </header>

                {!store ? (
                    <section className="space-y-4 rounded-2xl border p-5">
                        <div className="flex items-center gap-2 font-semibold">
                            <Store className="size-5" /> Primero configura tu
                            tienda pública
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Completa el perfil y actívalo para poder solicitar
                            publicidad.
                        </p>
                        <Button asChild>
                            <Link href="/settings/public-profile">
                                Configurar mi tienda
                            </Link>
                        </Button>
                    </section>
                ) : !store.is_active ? (
                    <section className="space-y-4 rounded-2xl border p-5">
                        <h2 className="font-semibold">
                            {store.title} está inactiva
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Activa tu perfil público antes de solicitar una
                            promoción.
                        </p>
                        <Button asChild>
                            <Link href="/settings/public-profile">
                                Activar tienda
                            </Link>
                        </Button>
                    </section>
                ) : (
                    <>
                        <section className="rounded-2xl border bg-card p-5">
                            <p className="text-sm text-muted-foreground">
                                Tienda solicitante
                            </p>
                            <h2 className="mt-1 text-lg font-bold">
                                {store.title}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                redcliente.cl/tienda/{store.slug}
                            </p>
                            {activeAdExpiresAt && (
                                <p className="mt-3 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">
                                    Tu anuncio está activo hasta{' '}
                                    {new Date(activeAdExpiresAt).toLocaleString(
                                        'es-CL',
                                        {
                                            dateStyle: 'medium',
                                            timeStyle: 'short',
                                            timeZone: 'America/Santiago',
                                        },
                                    )}
                                    .
                                </p>
                            )}
                        </section>

                        {latestRequest && (
                            <section className="rounded-2xl border p-5">
                                <h2 className="font-semibold">
                                    Solicitud más reciente
                                </h2>
                                <p className="mt-2 text-sm">
                                    {latestRequest.days} días ·{' '}
                                    {statuses[latestRequest.status]}
                                    {latestRequest.price > 0 &&
                                        ` · ${money(latestRequest.price)}`}
                                </p>
                                {latestRequest.note && (
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {latestRequest.note}
                                    </p>
                                )}
                            </section>
                        )}

                        {canRequest && packages.length > 0 ? (
                            <form
                                className="space-y-4 rounded-2xl border p-5"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    post('/marketplace/anunciar');
                                }}
                            >
                                <h2 className="text-lg font-bold">
                                    Duración de la promoción
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    El Master revisará la solicitud. Si la
                                    aprueba, la tienda aparecerá identificada
                                    como patrocinada durante el plazo
                                    seleccionado.
                                </p>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    {packages.map((packageOption) => (
                                        <button
                                            key={packageOption.id}
                                            type="button"
                                            aria-pressed={
                                                data.package_id ===
                                                packageOption.id.toString()
                                            }
                                            onClick={() =>
                                                setData(
                                                    'package_id',
                                                    packageOption.id.toString(),
                                                )
                                            }
                                            className={`flex min-h-16 flex-col items-start justify-center rounded-xl border px-4 py-3 text-left font-semibold ${data.package_id === packageOption.id.toString() ? 'border-primary bg-primary/10 text-primary' : 'hover:border-primary/50'}`}
                                        >
                                            <span>
                                                {packageOption.days}{' '}
                                                {packageOption.days === 1
                                                    ? 'día'
                                                    : 'días'}
                                            </span>
                                            <span className="text-sm font-normal">
                                                {money(packageOption.price)}
                                            </span>
                                        </button>
                                    ))}
                                </div>
                                {errors.package_id && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {errors.package_id}
                                    </p>
                                )}
                                {selectedPackage && (
                                    <p className="text-sm font-medium">
                                        Total de la promoción:{' '}
                                        {money(selectedPackage.price)}
                                    </p>
                                )}
                                <label className="block space-y-2 text-sm font-medium">
                                    Nota para el Master (opcional)
                                    <textarea
                                        className="min-h-24 w-full rounded-xl border bg-background p-3 font-normal"
                                        maxLength={500}
                                        value={data.note}
                                        onChange={(event) =>
                                            setData('note', event.target.value)
                                        }
                                        placeholder="Agrega detalles sobre la promoción que solicitas."
                                    />
                                </label>
                                {errors.note && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {errors.note}
                                    </p>
                                )}
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Enviando…'
                                        : 'Enviar solicitud'}
                                </Button>
                            </form>
                        ) : latestRequest?.status === 'pending' ? (
                            <p className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                                Ya tienes una solicitud pendiente. Podrás enviar
                                otra cuando el Master la revise.
                            </p>
                        ) : canRequest && packages.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                El Master todavía no ha publicado plazos y precios para anunciar tiendas.
                            </p>
                        ) : null}
                    </>
                )}
            </main>
        </AppLayout>
    );
}
