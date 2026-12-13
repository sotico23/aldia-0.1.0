import { Head, Link, usePage } from '@inertiajs/react';
import { Download, Phone, Users, AlertTriangle } from 'lucide-react';
import { PublicHeader, type PublicNavigation } from '@/components/public-header';

interface ApkApp {
    title: string;
    subtitle: string;
    file: string | null;
    photos_count: number;
    photo_1: string;
    photo_2: string;
    photo_3: string;
    photo_4: string;
    photo_5: string;
}

interface ApkConfig {
    download_visible: boolean;
    east: ApkApp;
    repartidor: ApkApp;
}

interface Props {
    title: string;
    subtitle: string;
    apk: ApkConfig;
    web_settings: {
        app_name: string;
        app_logo: string | null;
    };
    nav?: PublicNavigation;
}

const photoKeys = ['photo_1', 'photo_2', 'photo_3', 'photo_4', 'photo_5'] as const;
const apkApps = ['east', 'repartidor'] as const;

export default function ApkDownload({
    title,
    subtitle,
    apk,
    web_settings,
    nav,
}: Props) {
    const { auth } = usePage<any>().props;
    const appName = web_settings?.app_name || 'RedCliente';
    const appLogo = web_settings?.app_logo || null;
    const user = auth?.user;

    const isMaster = user?.roles?.includes('Master') ?? false;

    if (!apk.download_visible || !isMaster) {
        return (
            <div className="min-h-screen bg-[#f8f9fc] flex items-center justify-center">
                <div className="rounded-2xl border border-gray-200 bg-white p-8 text-center shadow-sm">
                    <AlertTriangle className="mx-auto mb-4 h-10 w-10 text-amber-500" />
                    <h2 className="mb-2 text-xl font-bold text-gray-900">
                        Descarga de APK no disponible
                    </h2>
                    <p className="text-gray-500">
                        Esta sección solo está configurada y visible para
                        usuarios con rol Master.
                    </p>
                </div>
            </div>
        );
    }

    return (
        <div className="flex min-h-screen flex-col bg-[#f8f9fc] font-sans">
            <Head title={title} />

            {/* Header */}
            <PublicHeader
                appName={appName}
                appLogo={appLogo}
                nav={nav}
                activePage="apk"
                showLogin={false}
            />

            <main className="flex-grow">
                <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
                    <div className="mb-12 text-center">
                        <h1 className="mb-3 text-3xl font-bold text-gray-900 sm:text-4xl">
                            {title}
                        </h1>
                        <p className="text-lg text-gray-600">{subtitle}</p>
                        <p className="mt-3 text-sm text-gray-600">
                            Usa la app de clientes para consultar comercios y
                            pedidos. Usa la app de repartidores para recibir y
                            gestionar entregas. Descarga el archivo desde esta
                            página e instálalo en tu dispositivo Android.
                        </p>
                    </div>

                    <div className="grid gap-8 sm:grid-cols-2 lg:grid-cols-2">
                        {apkApps.map((key) => {
                            const app = apk[key];
                            const isEast = key === 'east';
                            const photos = photoKeys
                                .map((pk) => app[pk])
                                .filter((url) => url);

                            return (
                                <div
                                    key={key}
                                    className="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm hover:shadow-md transition-colors"
                                >
                                    <div className="mb-4 flex items-start gap-3">
                                        <div
                                            className={cn(
                                                'flex h-12 w-12 items-center justify-center rounded-xl font-bold text-white',
                                                isEast
                                                    ? 'bg-amber-500'
                                                    : 'bg-emerald-500',
                                            )}
                                        >
                                            {isEast ? (
                                                <Users className="h-6 w-6" />
                                            ) : (
                                                <Phone className="h-6 w-6" />
                                            )}
                                        </div>
                                        <div>
                                            <h3
                                                className="mb-1 text-xl font-bold text-gray-900"
                                            >
                                                {app.title ||
                                                    (isEast
                                                        ? 'App Clientes (East)'
                                                        : 'App Repartidores')}
                                            </h3>
                                            <p className="text-sm text-gray-500">
                                                {app.subtitle ||
                                                    (isEast
                                                        ? 'App para clientes'
                                                        : 'App para repartidores')}
                                            </p>
                                        </div>
                                    </div>

                                    {app.file ? (
                                        <div className="mb-6">
                                            <a
                                                href={app.file}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center justify-center gap-2 w-full rounded-xl border border-gray-200 bg-amber-50 px-5 py-4 text-sm font-semibold text-amber-700 shadow-sm hover:bg-amber-100 transition-colors"
                                            >
                                                <Download className="h-5 w-5" />
                                                Descargar APK
                                            </a>
                                        </div>
                                    ) : (
                                        <div className="mb-6 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-4 text-center">
                                            <AlertTriangle className="mx-auto mb-2 h-5 w-5 text-amber-500" />
                                            <p className="text-xs text-amber-600/80 font-medium">
                                                Archivo APK no configurado aún desde
                                                Configuración Web.
                                            </p>
                                        </div>
                                    )}

                                    {photos.length > 0 && (
                                        <div>
                                            <p className="mb-3 text-xs font-semibold text-gray-400 uppercase tracking-wider">
                                                Capturas de la app
                                            </p>
                                            <div className="grid gap-3">
                                                {photos.map((url, idx) => (
                                                    <div
                                                        key={idx}
                                                        className="aspect-[4/3] rounded-xl border border-gray-200 bg-gray-50 overflow-hidden"
                                                    >
                                                        <img
                                                            src={url}
                                                            alt=""
                                                            className="h-full w-full object-cover"
                                                            onError={(e) => {
                                                                (e.target as HTMLImageElement).style.display =
                                                                    'none';
                                                            }}
                                                        />
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    <div className="mt-12 flex items-center justify-center">
                        <p className="text-xs text-gray-400">
                            Configurable desde Configuración Web &gt; Páginas
                            (solo Masters).
                        </p>
                    </div>
                </div>
            </main>
        </div>
    );
}

function cn(...classes: (string | undefined | null | boolean)[]): string {
    return classes.filter(Boolean).join(' ');
}
