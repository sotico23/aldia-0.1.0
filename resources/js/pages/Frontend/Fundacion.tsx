import { contacto } from '@/routes';
import { Head, Link } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import { HeartHandshake, GraduationCap, Globe2, Sparkles } from 'lucide-react';
import { PublicHeader } from '@/components/public-header';

interface Props {
    title: string;
    subtitle?: string;
    content: string;
    image?: string;
    nav_extra?: Record<string, string>;
    web_settings: {
        app_name: string;
        app_logo: string | null;
    };
    nav?: any;
}

export default function Fundacion({
    title,
    subtitle,
    content,
    image,
    nav_extra,
    web_settings,
    nav,
}: Props) {
    const appName = web_settings?.app_name || 'RedCliente';
    const appLogo = web_settings?.app_logo || null;

    return (
        <div className="flex min-h-screen flex-col bg-stone-50 font-sans">
            <Head title={title} />

            {/* Header */}
            <PublicHeader
                appName={appName}
                appLogo={appLogo}
                nav={nav}
                activePage="fundacion"
                tone="rose"
                brandPrefix="Fundación"
            />

            {/* Hero Section */}
            <section className="relative overflow-hidden pt-10 pb-16 sm:pt-20 sm:pb-32">
                <div className="absolute inset-0 z-0 bg-rose-900/5" />

                <div className="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="items-center lg:grid lg:grid-cols-12 lg:gap-16">
                        <div className="mb-12 text-center lg:col-span-5 lg:mb-0 lg:text-left">
                            <div className="mb-6 inline-flex items-center gap-2 rounded-full bg-rose-100 px-4 py-2 text-sm font-semibold tracking-wider text-rose-700 uppercase">
                                <Sparkles className="h-4 w-4" />{' '}
                                {nav_extra?.fundacion_badge || 'Impacto Social'}
                            </div>
                            <h1 className="mb-6 text-3xl leading-tight font-extrabold tracking-tight break-words text-stone-900 sm:text-5xl">
                                {title || (
                                    <>
                                        <span className="bg-gradient-to-r from-rose-500 to-orange-500 bg-clip-text text-transparent">
                                            educación y ayuda
                                        </span>
                                    </>
                                )}
                            </h1>
                            <p className="mb-8 text-base leading-relaxed text-stone-600 sm:text-xl">
                                {subtitle ||
                                    'Aprender a emprender desde la comunidad.'}
                            </p>
                            <div className="flex flex-col justify-center gap-4 sm:flex-row lg:justify-start">
                                <Link href={contacto()} className="rounded-full text-center bg-rose-600 px-8 py-4 font-bold text-white shadow-lg shadow-rose-600/30 transition hover:bg-rose-700">
                                    {nav_extra?.fundacion_btn_primary ||
                                        'Proponer una actividad'}
                                </Link>
                                <a href="#propuesta" className="rounded-full text-center border-2 border-stone-200 bg-white px-8 py-4 font-bold text-stone-700 transition hover:border-rose-500 hover:text-rose-600">
                                    {nav_extra?.fundacion_btn_secondary ||
                                        'Conoce la propuesta'}
                                </a>
                            </div>
                        </div>

                        <div className="relative lg:col-span-7">
                            <div className="absolute -inset-4 z-0 rounded-[3rem] bg-gradient-to-r from-rose-500/20 to-orange-500/20 blur-2xl" />
                            <img
                                src={image || '/images/ngo_foundation.png'}
                                alt="Encuentro comunitario"
                                className="relative z-10 h-72 w-full rounded-3xl object-cover shadow-2xl sm:h-[500px] sm:rounded-[2.5rem]"
                            />

                            {/* Floating Card */}
                            <div className="absolute -bottom-8 -left-8 z-20 hidden max-w-xs rounded-3xl border border-stone-100 bg-white p-6 shadow-xl sm:block">
                                <div className="mb-3 flex items-center gap-4">
                                    <div className="flex h-12 w-12 items-center justify-center rounded-full bg-orange-100 text-orange-600">
                                        <GraduationCap className="h-6 w-6" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium text-stone-500">
                                            {nav_extra?.fundacion_stats_desc ||
                                                'Punto de partida'}
                                        </p>
                                        <p className="text-2xl font-bold text-stone-900">
                                            {nav_extra?.fundacion_stats_num ||
                                                'Un taller'}
                                        </p>
                                    </div>
                                </div>
                                <p className="text-sm text-stone-600">
                                    {nav_extra?.fundacion_stats_sub ||
                                        'Una idea para aprender a calcular costos con productos de tu comunidad.'}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Dynamic Content Section */}
            <section id="propuesta" className="scroll-mt-24 flex-grow bg-white py-24">
                <div className="mx-auto max-w-4xl px-4 text-center sm:px-6 w-full min-w-0">
                    <HeartHandshake className="mx-auto mb-8 h-16 w-16 text-rose-500" />
                    <h2 className="mb-8 text-3xl font-bold text-stone-900">
                        {nav_extra?.fundacion_purpose_title ||
                            'Qué queremos hacer'}
                    </h2>
                    <div
                        className="prose prose-rose prose-lg mx-auto overflow-x-auto text-left leading-relaxed break-words text-stone-600"
                        dangerouslySetInnerHTML={{
                            __html: DOMPurify.sanitize(
                                content ||
                                    'Queremos conocer las necesidades de quienes emprenden.',
                            ),
                        }}
                    />
                </div>
            </section>

            {/* Footer Minimal */}
            <footer className="bg-stone-900 py-12 text-stone-400">
                <div className="mx-auto max-w-7xl px-4 text-center w-full min-w-0">
                    <Globe2 className="mx-auto mb-4 h-8 w-8 text-stone-600" />
                    <p className="font-semibold text-stone-300">
                        Fundación {appName}
                    </p>
                    <p className="mt-2 text-sm">
                        © {new Date().getFullYear()}. Ayudando a construir un mundo mejor.
                    </p>
                </div>
            </footer>
        </div>
    );
}
