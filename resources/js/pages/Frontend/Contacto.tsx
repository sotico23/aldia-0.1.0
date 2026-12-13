import { Head, Link } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import { PublicHeader, type PublicNavigation } from '@/components/public-header';
import { feedback } from '@/routes';

interface Props {
    title: string;
    subtitle: string;
    content: string;
    whatsapp_contact_url?: string | null;
    web_settings: {
        app_name: string;
        app_logo: string | null;
    };
    nav?: PublicNavigation;
}

export default function Contacto({
    title,
    subtitle,
    content,
    whatsapp_contact_url,
    web_settings,
    nav,
}: Props) {
    const appName = web_settings.app_name || 'RedCliente';

    return (
        <div className="flex min-h-screen flex-col bg-slate-50">
            <Head title={title} />
            <PublicHeader
                appName={appName}
                appLogo={web_settings.app_logo}
                nav={nav}
                activePage="contacto"
                canRegister
            />
            <main className="mx-auto w-full max-w-4xl flex-1 px-4 py-12 sm:px-6 sm:py-16">
                <h1 className="text-3xl font-extrabold tracking-tight text-gray-900 sm:text-5xl">
                    {title}
                </h1>
                <p className="mt-4 text-lg text-gray-600">{subtitle}</p>
                <div className="mt-6 flex flex-wrap gap-3">
                    {whatsapp_contact_url && (
                        <a
                            href={whatsapp_contact_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex min-h-11 items-center rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800"
                        >
                            Escríbenos por WhatsApp
                        </a>
                    )}
                    {(nav?.feedback_visible ?? true) && (
                        <Link
                            href={feedback()}
                            className="inline-flex min-h-11 items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-50"
                        >
                            Ir a {nav?.feedback || 'Feedback'}
                        </Link>
                    )}
                </div>
                <article
                    className="prose mt-8 max-w-none rounded-xl border bg-white p-5 break-words sm:p-8"
                    dangerouslySetInnerHTML={{ __html: DOMPurify.sanitize(content) }}
                />
            </main>
        </div>
    );
}

