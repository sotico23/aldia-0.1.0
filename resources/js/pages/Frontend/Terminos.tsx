import { Head } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import { FileText, Mail, Phone, MapPin } from 'lucide-react';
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

export default function Terminos({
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
                activePage="terminos"
                canRegister
            />

            {/* Hero Section */}
            <section className="relative overflow-hidden bg-white pt-10 pb-16 sm:pt-16 sm:pb-32">
                <div className="absolute inset-x-0 bottom-0 h-1/2 bg-slate-50" />
                <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="mx-auto mb-8 max-w-3xl text-center sm:mb-16 w-full min-w-0">
                        <h1 className="mb-6 text-4xl font-extrabold tracking-tight text-gray-900 sm:text-5xl md:text-6xl">
                            Términos y{' '}
                            <span className="bg-gradient-to-r from-amber-500 to-orange-600 bg-clip-text text-amber-500 text-transparent">
                                Condiciones
                            </span>
                        </h1>
                        <p className="text-base leading-relaxed text-gray-500 sm:text-xl">
                            {subtitle ||
                                title ||
                                'Conoce los términos que rigen el uso de nuestra plataforma.'}
                        </p>
                    </div>

                    <div className="group relative mx-auto max-w-5xl overflow-hidden rounded-3xl shadow-2xl shadow-amber-900/10 w-full min-w-0">
                        <div className="absolute inset-0 z-10 bg-gradient-to-t from-gray-900/60 to-transparent" />
                        <img
                            src={image || '/images/legal_terms.png'}
                            alt="Términos y Condiciones"
                            className="h-72 w-full object-cover transition-transform duration-700 group-hover:scale-105 sm:h-[500px]"
                        />
                        <div className="absolute right-0 bottom-0 left-0 z-20 p-4 text-white transition-transform duration-300 sm:translate-y-4 sm:p-8 sm:group-hover:translate-y-0">
                            <h3 className="mb-2 text-xl font-bold sm:text-3xl">
                                Términos de Uso
                            </h3>
                            <p className="text-gray-200">
                                Condiciones para el uso de nuestros servicios.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Content */}
            <section className="flex-grow bg-slate-50 py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="prose prose-lg prose-amber max-w-none break-words text-gray-600">
                        <h2 className="mb-6 border-b border-gray-200 pb-4 text-3xl font-bold text-gray-900">
                            Términos y Condiciones Generales
                        </h2>
                        <div
                            className="prose prose-lg prose-amber max-w-none overflow-x-auto leading-relaxed break-words"
                            dangerouslySetInnerHTML={{
                                __html: DOMPurify.sanitize(
                                    content ||
                                        'Los términos y condiciones están en construcción.',
                                ),
                            }}
                        />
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
