import { Head, Link, usePage } from '@inertiajs/react';
import {
    Search,
    Store,
    ArrowUpRight,
    ShoppingBag,
    Trophy,
    Megaphone,
} from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { index, show } from '@/routes/marketplace';
import type { User as UserType } from '@/types';

type Shop = {
    id: number;
    title: string;
    slug: string;
    ranked?: boolean;
    user: {
        name: string | null;
        ciudad: string | null;
        profile_photo_url: string | null;
        cover_photo_url: string | null;
    };
};
type Product = {
    id: number;
    name: string;
    price: number;
    image: string | null;
    slug: string;
    store: string;
};
type Props = {
    profiles: { data: Shop[] };
    ads?: Shop[];
    matches?: Pick<Shop, 'id' | 'slug' | 'title'>[];
    categories?: string[];
    filters?: { q: string; category: string; sort: string };
    products?: {
        data: Product[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};
const money = new Intl.NumberFormat('es-CL', {
    style: 'currency',
    currency: 'CLP',
});
function Shops({
    shops,
    sponsored = false,
}: {
    shops: Shop[];
    sponsored?: boolean;
}) {
    if (!shops.length) return null;
    return (
        <section className="space-y-3">
            <h2 className="flex items-center gap-2 text-base font-bold">
                {sponsored ? (
                    <Megaphone className="size-4 text-amber-600" />
                ) : (
                    <Trophy className="size-4 text-emerald-600" />
                )}
                {sponsored
                    ? 'Tiendas patrocinadas'
                    : shops.some((s) => s.ranked)
                      ? 'Más vendidas'
                      : 'Conoce las tiendas'}
            </h2>
            <div className="grid grid-cols-2 gap-3 @min-[46rem]:grid-cols-4">
                {shops.map((s, i) => (
                    <a
                        key={s.id}
                        href={show.url(s.slug)}
                        className="group overflow-hidden rounded-2xl border bg-card transition hover:border-emerald-500 hover:shadow-md"
                    >
                        <div className="relative h-16 bg-gradient-to-br from-emerald-100 via-teal-50 to-sky-100 sm:h-20">
                            {s.user.cover_photo_url && (
                                <img
                                    src={s.user.cover_photo_url}
                                    alt=""
                                    className="size-full object-cover"
                                />
                            )}
                            <span className="absolute top-2 right-2 rounded-full bg-slate-950/80 px-2 py-1 text-[10px] font-semibold text-white">
                                {sponsored
                                    ? 'Patrocinada'
                                    : s.ranked
                                      ? '#' + (i + 1)
                                      : 'Tienda'}
                            </span>
                            <div className="absolute -bottom-4 left-3 grid size-11 place-items-center overflow-hidden rounded-xl border-2 border-background bg-card font-bold shadow-sm">
                                {s.user.profile_photo_url ? (
                                    <img
                                        src={s.user.profile_photo_url}
                                        alt=""
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <Store className="size-5" />
                                )}
                            </div>
                        </div>
                        <div className="px-3 pt-6 pb-3">
                            <h3 className="line-clamp-2 text-sm font-bold [overflow-wrap:anywhere]">
                                {s.title}
                            </h3>
                            <div className="mt-1 flex items-center justify-between gap-1 text-xs text-muted-foreground">
                                <span className="truncate">
                                    {s.user.ciudad || 'Visitar tienda'}
                                </span>
                                <ArrowUpRight className="size-4 shrink-0" />
                            </div>
                        </div>
                    </a>
                ))}
            </div>
        </section>
    );
}

export default function MarketplaceIndex({
    profiles,
    ads = [],
    products,
    categories = [],
    matches = [],
    filters,
}: Props) {
    const { auth, web_settings } = usePage<{
        auth: { user: UserType | null };
        web_settings?: {
            app_name?: string;
            app_description?: string;
            app_keywords?: string;
        };
    }>().props;
    const field =
        'h-11 w-full min-w-0 rounded-xl border bg-background px-3 text-sm';
    const content = (
        <>
            <Head
                title={'Tiendas | ' + (web_settings?.app_name || 'RedCliente')}
            >
                <meta
                    name="description"
                    content={web_settings?.app_description}
                />
                <meta name="keywords" content={web_settings?.app_keywords} />
            </Head>
            <div className="@container mx-auto w-full max-w-7xl min-w-0 space-y-7 px-3 py-6 sm:px-6">
                <section
                    id="tiendas"
                    className="space-y-5 rounded-3xl border bg-muted/20 p-4 sm:p-6"
                >
                    <header>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Tiendas
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Explora promociones y descubre comercios destacados.
                        </p>
                    </header>
                    <Shops shops={ads} sponsored />
                    <Shops shops={profiles.data} />
                    {!profiles.data.length && !ads.length && (
                        <p className="text-muted-foreground">
                            Todavía no hay tiendas disponibles.
                        </p>
                    )}
                </section>
                <section
                    id="catalogo"
                    className="scroll-mt-20 space-y-5 rounded-3xl border bg-card p-4 sm:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="flex items-center gap-2 text-xl font-bold">
                            <ShoppingBag className="size-5 text-emerald-600" />
                            Explora productos
                        </h2>
                        <span className="text-sm text-muted-foreground">
                            {products?.total ?? 0} resultados
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Productos de distintas tiendas en un solo catálogo.
                    </p>
                    <form
                        action={index.url() + '#catalogo'}
                        method="get"
                        className="grid grid-cols-1 gap-2 rounded-2xl bg-muted/60 p-3 @min-[28rem]:grid-cols-2 @min-[54rem]:grid-cols-[2fr_1fr_1fr_auto]"
                    >
                        <input
                            className={field}
                            name="q"
                            type="search"
                            aria-label="Buscar productos o tiendas"
                            defaultValue={filters?.q}
                            maxLength={100}
                            placeholder="Producto, categoría o tienda"
                        />
                        <select
                            className={field}
                            name="category"
                            aria-label="Categoría"
                            defaultValue={filters?.category}
                        >
                            <option value="">Todas las categorías</option>
                            {categories.map((c) => (
                                <option key={c}>{c}</option>
                            ))}
                        </select>
                        <select
                            className={field}
                            name="sort"
                            aria-label="Ordenar productos"
                            defaultValue={filters?.sort}
                        >
                            <option value="mix">Variedad de tiendas</option>
                            <option value="new">Lo más nuevo</option>
                            <option value="asc">Menor precio</option>
                            <option value="desc">Mayor precio</option>
                        </select>
                        <button className="flex min-h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 font-semibold text-white hover:bg-emerald-800">
                            <Search className="size-4" /> Buscar
                        </button>
                    </form>
                    {(filters?.q ||
                        filters?.category ||
                        (filters?.sort && filters.sort !== 'mix')) && (
                        <a
                            href={index.url() + '#catalogo'}
                            className="block text-sm font-medium underline"
                        >
                            Limpiar filtros
                        </a>
                    )}
                    {matches.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            Tiendas encontradas
                            {matches.map((s) => (
                                <a
                                    key={s.id}
                                    className="rounded-full border px-3 py-1 [overflow-wrap:anywhere] hover:border-emerald-600"
                                    href={show.url(s.slug)}
                                >
                                    {s.title}
                                </a>
                            ))}
                        </div>
                    )}
                    <div className="grid grid-cols-2 gap-3 @min-[32rem]:grid-cols-3 @min-[48rem]:grid-cols-4 @min-[62rem]:grid-cols-5 @min-[75rem]:grid-cols-6">
                        {products?.data.map((p) => (
                            <a
                                key={p.id}
                                href={
                                    show.url(p.slug, {
                                        query: { producto: p.id },
                                    }) +
                                    '#producto-' +
                                    p.id
                                }
                                className="group min-w-0 overflow-hidden rounded-2xl border bg-card transition hover:shadow-md"
                            >
                                <div className="grid aspect-square place-items-center overflow-hidden bg-muted">
                                    {p.image ? (
                                        <img
                                            loading="lazy"
                                            src={p.image}
                                            alt={p.name}
                                            className="size-full object-cover transition-transform group-hover:scale-105"
                                        />
                                    ) : (
                                        <ShoppingBag className="size-10 text-muted-foreground" />
                                    )}
                                </div>
                                <div className="space-y-1 p-3">
                                    <p className="truncate text-xs text-muted-foreground">
                                        {p.store}
                                    </p>
                                    <h3 className="line-clamp-2 min-h-10 text-sm [overflow-wrap:anywhere]">
                                        {p.name}
                                    </h3>
                                    <strong className="block text-lg font-bold [overflow-wrap:anywhere] text-emerald-700 dark:text-emerald-400">
                                        {money.format(p.price)}
                                    </strong>
                                </div>
                            </a>
                        ))}
                    </div>
                    {products?.total === 0 && (
                        <p className="rounded-xl border border-dashed p-8 text-center">
                            No se encontraron productos. Prueba otra categoría o
                            busca por tienda.
                        </p>
                    )}
                    {products && products.last_page > 1 && (
                        <nav
                            aria-label="Páginas de productos"
                            className="flex flex-wrap items-center justify-center gap-4 text-sm"
                        >
                            {products.prev_page_url && (
                                <Link
                                    className="rounded-lg border p-3"
                                    href={products.prev_page_url + '#catalogo'}
                                >
                                    Anterior
                                </Link>
                            )}
                            {products.current_page} de {products.last_page}
                            {products.next_page_url && (
                                <Link
                                    className="rounded-lg border p-3"
                                    href={products.next_page_url + '#catalogo'}
                                >
                                    Siguiente
                                </Link>
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
    return auth.user ? (
        <AppLayout breadcrumbs={[{ title: 'Tiendas', href: index.url() }]}>
            {content}
        </AppLayout>
    ) : (
        <main>{content}</main>
    );
}
