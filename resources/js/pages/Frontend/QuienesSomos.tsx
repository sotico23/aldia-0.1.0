import { Head } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import { Target, Users, Zap } from 'lucide-react';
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

export default function QuienesSomos({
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
        <div className="flex min-h-screen flex-col bg-slate-50 font-sans">
            <Head title={title} />

            {/* Header */}
            <PublicHeader
                appName={appName}
                appLogo={appLogo}
                nav={nav}
                activePage="quienes-somos"
                canRegister
            />

            {/* Hero Section */}
            <section className="relative overflow-hidden bg-white pt-10 pb-16 sm:pt-16 sm:pb-32">
                <div className="absolute inset-x-0 bottom-0 h-1/2 bg-slate-50" />
                <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="mx-auto mb-8 max-w-3xl text-center sm:mb-16 w-full min-w-0">
                        <h1 className="mb-6 text-4xl font-extrabold tracking-tight text-gray-900 sm:text-5xl md:text-6xl">
                            {title || 'Quiénes somos'}
                        </h1>
                        <p className="text-base leading-relaxed text-gray-500 sm:text-xl">
                            {subtitle ||
                                title ||
                                'Conoce nuestra historia y propósito.'}
                        </p>
                    </div>

                    <div className="group relative mx-auto max-w-5xl overflow-hidden rounded-3xl shadow-2xl shadow-amber-900/10 w-full min-w-0">
                        <div className="absolute inset-0 z-10 bg-gradient-to-t from-gray-900/60 to-transparent" />
                        <img
                            src={image || '/images/about_us_team.png'}
                            alt="Nuestro equipo"
                            className="h-72 w-full object-cover transition-transform duration-700 group-hover:scale-105 sm:h-[500px]"
                        />
                        <div className="absolute right-0 bottom-0 left-0 z-20 p-4 text-white transition-transform duration-300 sm:translate-y-4 sm:p-8 sm:group-hover:translate-y-0">
                            <h3 className="mb-2 text-xl font-bold sm:text-3xl">
                                Del primer encargo al cierre de caja
                            </h3>
                            <p className="text-gray-200">
                                Un mismo pedido conecta al comercio, al cliente y al repartidor.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Content & Mission */}
            <section className="flex-grow bg-slate-50 py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="grid grid-cols-1 gap-12 lg:grid-cols-3">
                        <div className="prose prose-lg prose-amber min-w-0 break-words text-gray-600 lg:col-span-2">
                            <h2 className="mb-6 border-b border-gray-200 pb-4 text-3xl font-bold text-gray-900">
                                {nav_extra?.quienes_somos_vision_title ||
                                    'Nuestra Esencia'}
                            </h2>
                            <div
                                className="prose prose-lg prose-amber max-w-none overflow-x-auto leading-relaxed break-words"
                                dangerouslySetInnerHTML={{
                                    __html: DOMPurify.sanitize(
                                        content ||
                                            'Estamos trabajando arduamente en construir nuestra historia.',
                                    ),
                                }}
                            />
                        </div>

                        <div className="space-y-8">
                            <div className="rounded-2xl border border-gray-100 bg-white p-8 shadow-sm transition-shadow hover:shadow-md">
                                <div className="mb-6 flex h-12 w-12 items-center justify-center rounded-xl bg-amber-100 text-amber-600">
                                    <Target className="h-6 w-6" />
                                </div>
                                <h3 className="mb-3 text-xl font-bold text-gray-900">
                                    Nuestra Misión
                                </h3>
                                <p className="text-gray-600">
                                    {nav_extra?.quienes_somos_vision_content ||
                                        'Que un comercio pueda organizar sus ventas y entregas con la misma claridad con la que atiende en el mostrador.'}
                                </p>
                            </div>

                            <div className="rounded-2xl border border-gray-100 bg-white p-8 shadow-sm transition-shadow hover:shadow-md">
                                <div className="mb-6 flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-100 text-emerald-600">
                                    <Zap className="h-6 w-6" />
                                </div>
                                <h3 className="mb-3 text-xl font-bold text-gray-900">
                                    Menos trabajo repetido
                                </h3>
                                <p className="text-gray-600">
                                    Que los datos de un pedido sirvan también para preparar la venta y coordinar el despacho.
                                </p>
                            </div>

                            <div className="rounded-2xl border border-gray-100 bg-white p-8 shadow-sm transition-shadow hover:shadow-md">
                                <div className="mb-6 flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-100 text-emerald-600">
                                    <Users className="h-6 w-6" />
                                </div>
                                <h3 className="mb-3 text-xl font-bold text-gray-900">
                                    Escuchar en terreno
                                </h3>
                                <p className="text-gray-600">
                                    Una conversación con quien vende, compra o reparte nos ayuda a decidir qué mejorar primero.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Footer */}
            <footer className="border-t border-gray-200 bg-white py-12">
                <div className="mx-auto max-w-7xl px-4 text-center w-full min-w-0">
                    <img
                        src={appLogo || ''}
                        className="mx-auto mb-6 h-12 opacity-60 grayscale"
                        alt="Logo"
                        style={{ display: appLogo ? 'block' : 'none' }}
                    />
                    <p className="text-sm font-medium text-gray-500">
                        © {new Date().getFullYear()} {appName}. Todos los derechos reservados.
                    </p>
                </div>
            </footer>
        </div>
    );
}
