import { Head } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import { Mail, Phone, MapPin, Clock } from 'lucide-react';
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

export default function Contacto({
    title,
    subtitle,
    content,
    image,
    nav_extra,
    web_settings,
    nav,
}: Props) {
    const appName = web_settings?.app_name || 'GrowERP';
    const appLogo = web_settings?.app_logo || null;

    return (
        <div className="flex min-h-screen flex-col bg-slate-50 font-sans">
            <Head title={title} />

            {/* Header */}
            <PublicHeader
                appName={appName}
                appLogo={appLogo}
                nav={nav}
                activePage="contacto"
                canRegister
            />

            {/* Hero Section */}
            <section className="relative overflow-hidden bg-white pt-10 pb-16 sm:pt-16 sm:pb-32">
                <div className="absolute inset-x-0 bottom-0 h-1/2 bg-slate-50" />
                <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="mx-auto mb-8 max-w-3xl text-center sm:mb-16 w-full min-w-0">
                        <h1 className="mb-6 text-4xl font-extrabold tracking-tight text-gray-900 sm:text-5xl md:text-6xl">
                            Contáct{' '}
                            <span className="bg-gradient-to-r from-blue-500 to-indigo-600 bg-clip-text text-blue-500 text-transparent">
                                Nosotros
                            </span>
                        </h1>
                        <p className="text-base leading-relaxed text-gray-500 sm:text-xl">
                            {subtitle ||
                                title ||
                                'Estamos aquí para ayudarte. Escríbenos y te responderemos a la brevedad.'}
                        </p>
                    </div>

                    <div className="group relative mx-auto max-w-5xl overflow-hidden rounded-3xl shadow-2xl shadow-blue-900/10 w-full min-w-0">
                        <div className="absolute inset-0 z-10 bg-gradient-to-t from-gray-900/60 to-transparent" />
                        <img
                            src={image || '/images/contact_team.png'}
                            alt="Contacto"
                            className="h-72 w-full object-cover transition-transform duration-700 group-hover:scale-105 sm:h-[500px]"
                        />
                        <div className="absolute right-0 bottom-0 left-0 z-20 p-4 text-white transition-transform duration-300 sm:translate-y-4 sm:p-8 sm:group-hover:translate-y-0">
                            <h3 className="mb-2 text-xl font-bold sm:text-3xl">
                                Equipo de Soporte
                            </h3>
                            <p className="text-gray-200">
                                Consulta, soporte y atención al cliente.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Content & Contact Info */}
            <section className="flex-grow bg-slate-50 py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 w-full min-w-0">
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-12">
                        <div className="space-y-8">
                            <div className="prose prose-lg prose-blue max-w-none break-words text-gray-600">
                                <h2 className="mb-6 border-b border-gray-200 pb-4 text-3xl font-bold text-gray-900">
                                    Escríbenos
                                </h2>
                                <div
                                    className="prose prose-lg prose-blue max-w-none overflow-x-auto leading-relaxed break-words"
                                    dangerouslySetInnerHTML={{
                                        __html: DOMPurify.sanitize(
                                            content ||
                                                'Contenido de contacto en construcción.',
                                        ),
                                    }}
                                />
                            </div>

                            <div className="space-y-6">
                                <div className="flex items-start gap-4">
                                    <div className="flex shrink-0 items-center justify-center h-12 w-12 rounded-xl bg-blue-50 text-blue-600">
                                        <MapPin className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <h3 className="font-semibold text-gray-900">
                                            Dirección
                                        </h3>
                                        <p className="text-gray-600">
                                            Av. Principal 123, Ciudad
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-start gap-4">
                                    <div className="flex shrink-0 items-center justify-center h-12 w-12 rounded-xl bg-blue-50 text-blue-600">
                                        <Phone className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <h3 className="font-semibold text-gray-900">
                                            Teléfono
                                        </h3>
                                        <p className="text-gray-600">
                                            +56 2 1234 5678
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-start gap-4">
                                    <div className="flex shrink-0 items-center justify-center h-12 w-12 rounded-xl bg-blue-50 text-blue-600">
                                        <Mail className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <h3 className="font-semibold text-gray-900">
                                            Correo Electrónico
                                        </h3>
                                        <p className="text-gray-600">
                                            contacto@ejemplo.com
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-start gap-4">
                                    <div className="flex shrink-0 items-center justify-center h-12 w-12 rounded-xl bg-blue-50 text-blue-600">
                                        <Clock className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <h3 className="font-semibold text-gray-900">
                                            Horario
                                        </h3>
                                        <p className="text-gray-600">
                                            Lunes a Viernes 09:00 - 18:00
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="rounded-2xl border border-gray-200 bg-white p-8 shadow-sm">
                            <h3 className="mb-6 text-xl font-bold text-gray-900">
                                Formulario de Contacto
                            </h3>
                            <form className="space-y-4">
                                <div className="space-y-2">
                                    <label className="block text-sm font-medium text-gray-700">
                                        Nombre completo
                                    </label>
                                    <input
                                        type="text"
                                        className="w-full rounded-lg border border-gray-300 px-4 py-2 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                        placeholder="Juan Pérez"
                                    />
                                </div>
                                <div className="space-y-2">
                                    <label className="block text-sm font-medium text-gray-700">
                                        Correo electrónico
                                    </label>
                                    <input
                                        type="email"
                                        className="w-full rounded-lg border border-gray-300 px-4 py-2 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                        placeholder="juan@ejemplo.com"
                                    />
                                </div>
                                <div className="space-y-2">
                                    <label className="block text-sm font-medium text-gray-700">
                                        Asunto
                                    </label>
                                    <input
                                        type="text"
                                        className="w-full rounded-lg border border-gray-300 px-4 py-2 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                        placeholder="Consulta sobre..."
                                    />
                                </div>
                                <div className="space-y-2">
                                    <label className="block text-sm font-medium text-gray-700">
                                        Mensaje
                                    </label>
                                    <textarea
                                        rows={5}
                                        className="w-full rounded-lg border border-gray-300 px-4 py-2 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                        placeholder="Cuéntanos cómo podemos ayudarte..."
                                    />
                                </div>
                                <button
                                    type="button"
                                    className="w-full py-3 px-6 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-colors"
                                >
                                    Enviar Mensaje
                                </button>
                            </form>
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
                        © 2026 {appName}. Todos los derechos reservados.
                    </p>
                </div>
            </footer>
        </div>
    );
}
