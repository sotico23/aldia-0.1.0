import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    ChevronDown,
    ExternalLink,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { commercialGuides, index as courseCatalog } from '@/routes/lms/courses';

interface GuideLink {
    slug: string;
    title: string;
}

interface GuideSummary extends GuideLink {
    summary: string;
}

interface Guide {
    title: string;
    summary: string;
    screen: string;
    example: Record<string, string>;
    steps: string[];
    practice: string;
    moduleUrl: string | null;
}

interface Props {
    groups: { title: string; guides: GuideSummary[] }[];
    guide: Guide | null;
    previous: GuideLink | null;
    next: GuideLink | null;
}

function normalizeSearch(value: string) {
    return value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

function ModuleLink({
    url,
    children,
    className,
}: {
    url: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className={className}
        >
            {children}
        </a>
    );
}

function GuideStep({ step, guide }: { step: string; guide: Guide }) {
    const label = guide.title.split(' (')[0];
    const start = step.indexOf(label);

    if (!guide.moduleUrl || start === -1) {
        return step;
    }

    return (
        <>
            {step.slice(0, start)}
            <ModuleLink
                url={guide.moduleUrl}
                className="font-medium text-primary underline underline-offset-2"
            >
                {label}
                <span className="sr-only"> (abre en otra pestaña)</span>
            </ModuleLink>
            {step.slice(start + label.length)}
        </>
    );
}

export default function CommercialGuides({
    groups,
    guide,
    previous,
    next,
}: Props) {
    const [search, setSearch] = useState('');
    const terms = normalizeSearch(search.trim()).split(/\s+/).filter(Boolean);
    const visibleGroups = groups
        .map((group) => ({
            ...group,
            guides: group.guides.filter((item) => {
                const text = normalizeSearch(
                    `${group.title} ${item.title} ${item.summary} ${item.slug}`,
                );
                return terms.every((term) => text.includes(term));
            }),
        }))
        .filter((group) => group.guides.length > 0);
    const guideCount = new Set(
        visibleGroups.flatMap((group) => group.guides.map((item) => item.slug)),
    ).size;
    const title = guide?.title ?? 'Guías rápidas de la plataforma';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Catálogo de Cursos', href: courseCatalog.url() },
                { title: 'Guías rápidas', href: commercialGuides.url() },
            ]}
        >
            <Head title={title} />

            <div className="mx-auto w-full max-w-5xl min-w-0 space-y-8 px-4 py-6 sm:px-6 sm:py-10">
                <header className="space-y-3">
                    {guide && (
                        <Link
                            href={commercialGuides()}
                            className="inline-flex min-h-9 items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            Todas las guías
                        </Link>
                    )}
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">
                        {title}
                    </h1>
                    <p className="max-w-2xl text-muted-foreground">
                        {guide?.summary ??
                            'Busca una pantalla o explora un área. Cada guía incluye tres pasos, un ejemplo y una práctica breve.'}
                    </p>
                </header>

                {guide ? (
                    <>
                        <div className="grid min-w-0 gap-6 lg:grid-cols-2">
                            <section
                                aria-labelledby="guia-pasos"
                                className="space-y-4"
                            >
                                <h2
                                    id="guia-pasos"
                                    className="text-xl font-semibold"
                                >
                                    Paso a paso
                                </h2>
                                <ol className="list-decimal space-y-4 pl-5 text-sm leading-relaxed marker:font-semibold marker:text-primary">
                                    {guide.steps.map((step) => (
                                        <li key={step} className="pl-1">
                                            <GuideStep
                                                step={step}
                                                guide={guide}
                                            />
                                        </li>
                                    ))}
                                </ol>
                            </section>
                            <section
                                aria-labelledby="guia-ejemplo"
                                className="min-w-0 overflow-hidden rounded-xl border bg-card"
                            >
                                <div className="border-b bg-muted/50 px-4 py-3">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Vista de ejemplo
                                    </p>
                                    <h2
                                        id="guia-ejemplo"
                                        className="mt-1 font-semibold"
                                    >
                                        {guide.screen}
                                    </h2>
                                </div>
                                <dl className="grid gap-3 p-4 sm:grid-cols-2">
                                    {Object.entries(guide.example).map(
                                        ([field, value]) => (
                                            <div
                                                key={field}
                                                className="min-w-0 space-y-1"
                                            >
                                                <dt className="text-sm font-medium">
                                                    {field}
                                                </dt>
                                                <dd className="rounded-md border bg-background px-3 py-2 text-sm wrap-anywhere text-muted-foreground">
                                                    {value}
                                                </dd>
                                            </div>
                                        ),
                                    )}
                                </dl>
                            </section>
                        </div>
                        <section
                            aria-labelledby="guia-practica"
                            className="space-y-2 rounded-xl border bg-muted/40 p-4 sm:p-5"
                        >
                            <h2 id="guia-practica" className="font-semibold">
                                Práctica rápida
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {guide.practice}
                            </p>
                        </section>
                        <nav
                            aria-label="Acciones de la guía"
                            className="flex flex-wrap gap-3"
                        >
                            {guide.moduleUrl && (
                                <Button asChild className="w-full sm:w-auto">
                                    <ModuleLink url={guide.moduleUrl}>
                                        Abrir módulo en otra pestaña
                                        <ExternalLink aria-hidden="true" />
                                    </ModuleLink>
                                </Button>
                            )}
                            {previous && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-auto w-full whitespace-normal sm:w-auto"
                                >
                                    <Link
                                        href={commercialGuides({
                                            guide: previous.slug,
                                        })}
                                    >
                                        <ArrowLeft aria-hidden="true" />
                                        Anterior · {previous.title}
                                    </Link>
                                </Button>
                            )}
                            {next ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-auto w-full text-left whitespace-normal sm:w-auto"
                                >
                                    <Link
                                        href={commercialGuides({
                                            guide: next.slug,
                                        })}
                                    >
                                        Siguiente · {next.title}
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            ) : (
                                <Button asChild variant="outline">
                                    <Link href={commercialGuides()}>
                                        Volver a las guías
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    </>
                ) : (
                    <section
                        aria-label="Catálogo de guías"
                        className="space-y-4"
                    >
                        <div className="space-y-2">
                            <label
                                htmlFor="buscar-guia"
                                className="block text-sm font-medium"
                            >
                                Buscar una guía
                            </label>
                            <div className="flex items-center gap-2">
                                <Input
                                    id="buscar-guia"
                                    type="search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Ej. inventario, caja, citas"
                                    className="min-w-0"
                                />
                                {search && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setSearch('')}
                                    >
                                        Limpiar
                                    </Button>
                                )}
                            </div>
                            <p
                                className="text-sm text-muted-foreground"
                                role="status"
                            >
                                {guideCount}{' '}
                                {guideCount === 1
                                    ? 'guía disponible'
                                    : 'guías disponibles'}
                            </p>
                        </div>
                        {visibleGroups.length === 0 && (
                            <p className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                                No encontramos guías. Prueba con el nombre del
                                módulo o del área.
                            </p>
                        )}
                        {visibleGroups.map((group) => (
                            <details
                                key={`${group.title}-${terms.length > 0}`}
                                open={terms.length > 0 || undefined}
                                className="group rounded-xl border bg-card"
                            >
                                <summary className="flex min-h-12 cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-4 py-3 font-semibold focus-visible:outline-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                                    <span>{group.title}</span>
                                    <span className="flex shrink-0 items-center gap-2 text-sm font-normal text-muted-foreground">
                                        {group.guides.length}
                                        <ChevronDown
                                            aria-hidden="true"
                                            className="size-4 transition-transform group-open:rotate-180"
                                        />
                                    </span>
                                </summary>
                                <ul className="grid gap-3 px-3 pb-3 sm:grid-cols-2 sm:px-4 sm:pb-4">
                                    {group.guides.map((item) => (
                                        <li key={item.slug}>
                                            <Link
                                                href={commercialGuides({
                                                    guide: item.slug,
                                                })}
                                                className="flex h-full items-start gap-3 rounded-lg border bg-background p-3 transition-colors hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-ring sm:p-4"
                                            >
                                                <BookOpen
                                                    aria-hidden="true"
                                                    className="mt-0.5 size-5 shrink-0 text-primary"
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block font-semibold">
                                                        {item.title}
                                                    </span>
                                                    <span className="mt-1 block text-sm text-muted-foreground">
                                                        {item.summary}
                                                    </span>
                                                </span>
                                                <ArrowRight
                                                    aria-hidden="true"
                                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        ))}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
