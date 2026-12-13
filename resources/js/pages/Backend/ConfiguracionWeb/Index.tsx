import { Deferred, Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import {
    LayoutGrid,
    List,
    Upload,
    Link as LinkIcon,
    X,
    Image as ImageIcon,
    Plus,
    Trash2,
    RefreshCw,
    Check,
    Users,
    ServerCog,
} from 'lucide-react';
import { lazy, Suspense, useState, useRef, useEffect } from 'react';
import { toast } from 'sonner';
import { index as maintenanceIndex } from '@/actions/App/Http/Controllers/Backend/MaintenanceController';
import {
    update as updateWebSettings,
    updatePages,
    updateWhatsAppContact,
} from '@/actions/App/Http/Controllers/Backend/WebSettingController';
import { sounds as soundSettings } from '@/routes/configuracion-web';
import ErrorBoundary from '@/components/error-boundary';
import RichEditor from '@/components/rich-editor';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import '@/components/ui/textarea';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

const EmailMarketingPage = lazy(() => import('./EmailMarketing'));
const GlobalPayments = lazy(() => import('./GlobalPayments'));
const Gateways = lazy(() => import('./Gateways'));
const Marketplace = lazy(() => import('./Marketplace'));
const WalletSettings = lazy(() => import('./WalletSettings'));
const WebhooksPage = lazy(() => import('./Webhooks'));
const FinancialAutomations = lazy(() => import('./FinancialAutomations'));
const RepartidorSolicitudes = lazy(() => import('./RepartidorSolicitudes'));

interface Caracteristica {
    icono: string;
    titulo: string;
    descripcion: string;
}

interface Plan {
    nombre: string;
    precio: string;
    periodo: string;
    duracion_valor?: number;
    duracion_unidad?: 'days' | 'months' | 'years';
    descripcion: string;
    popular: boolean;
    caracteristicas: string[];
    permisos?: string[];
}

interface ThemePreset {
    id: string;
    label: string;
    primary: string;
    secondary: string;
    accent: string;
}

type ThemeColorKey = 'primary_color' | 'secondary_color' | 'accent_color';

const themeColorFields: {
    key: ThemeColorKey;
    label: string;
    description: string;
}[] = [
    {
        key: 'primary_color',
        label: 'Color primario',
        description: 'Botones, enlaces y acentos principales',
    },
    {
        key: 'secondary_color',
        label: 'Color secundario',
        description: 'Fondos suaves y estados secundarios',
    },
    {
        key: 'accent_color',
        label: 'Color de acento',
        description: 'Resaltados, gráficos e indicadores',
    },
];

interface WebSetting {
    id: number;
    app_name: string;
    app_logo: string | null;
    app_favicon: string | null;
    app_title: string;
    app_description: string | null;
    app_keywords: string | null;
    app_author: string | null;
    theme_preset?: string | null;
    primary_color?: string | null;
    secondary_color?: string | null;
    accent_color?: string | null;
    timezone: string;
    locale: string;
    currency: string;
    currency_symbol: string;
    maintenance_mode: boolean;
    hero_titulo?: string;
    hero_subtitulo?: string;
    hero_boton_principal?: string;
    hero_boton_secundario?: string;
    hero_badge?: string;
    caracteristicas?: Caracteristica[];
    planes?: Plan[];
    cta_titulo?: string;
    cta_descripcion?: string;
    cta_boton?: string;
    nav_app_brand_visible?: boolean;
    nav_quienes_somos_visible?: boolean;
    nav_quienes_somos_label?: string;
    nav_quienes_somos_subtitle?: string;
    nav_quienes_somos_content?: string;
    nav_quienes_somos_image?: string;
    nav_feedback_visible?: boolean;
    nav_feedback_label?: string;
    nav_feedback_subtitle?: string;
    nav_feedback_content?: string;
    nav_feedback_image?: string;
    nav_fundacion_visible?: boolean;
    nav_fundacion_label?: string;
    nav_fundacion_subtitle?: string;
    nav_fundacion_content?: string;
    nav_fundacion_image?: string;
    web_terminos_visible?: boolean;
    web_terminos_label?: string;
    web_terminos_subtitle?: string;
    web_terminos_content?: string;
    web_privacidad_visible?: boolean;
    web_privacidad_label?: string;
    web_privacidad_subtitle?: string;
    web_privacidad_content?: string;
    web_contacto_visible?: boolean;
    web_contacto_label?: string;
    web_contacto_subtitle?: string;
    web_contacto_content?: string;
    telegram_login_bot_name?: string;
    whatsapp_contact_url?: string | null;
    telegram_login_bot_token?: string;
    telegram_login_redirect_uri?: string;
    apk_download_visible?: boolean;
    apk_east_title?: string;
    apk_east_subtitle?: string;
    apk_east_file?: string;
    apk_east_photos_count?: number;
    apk_east_photo_1?: string;
    apk_east_photo_2?: string;
    apk_east_photo_3?: string;
    apk_east_photo_4?: string;
    apk_east_photo_5?: string;
    apk_repartidor_title?: string;
    apk_repartidor_subtitle?: string;
    apk_repartidor_file?: string;
    apk_repartidor_photos_count?: number;
    apk_repartidor_photo_1?: string;
    apk_repartidor_photo_2?: string;
    apk_repartidor_photo_3?: string;
    apk_repartidor_photo_4?: string;
    apk_repartidor_photo_5?: string;
}

interface FormFields {
    _method: string;
    app_name: string;
    app_logo: string;
    app_logo_file: File | null;
    app_favicon: string;
    app_favicon_file: File | null;
    app_title: string;
    app_description: string;
    app_keywords: string;
    app_author: string;
    theme_preset: string;
    primary_color: string;
    secondary_color: string;
    accent_color: string;
    timezone: string;
    locale: string;
    currency: string;
    currency_symbol: string;
    maintenance_mode: boolean;
    hero: {
        titulo: string;
        subtitulo: string;
        boton_principal: string;
        boton_secundario: string;
        badge: string;
    };
    caracteristicas: Caracteristica[];
    planes: Plan[];
    cta: {
        titulo: string;
        descripcion: string;
        boton: string;
    };
    nav: {
        app_brand_visible: boolean;
        quienes_somos_visible: boolean;
        quienes_somos_label: string;
        quienes_somos_subtitle: string;
        quienes_somos_content: string;
        quienes_somos_image: string;
        quienes_somos_image_file: File | null;
        feedback_visible: boolean;
        feedback_label: string;
        feedback_subtitle: string;
        feedback_content: string;
        feedback_image: string;
        feedback_image_file: File | null;
        fundacion_visible: boolean;
        fundacion_label: string;
        fundacion_subtitle: string;
        fundacion_content: string;
        fundacion_image: string;
        fundacion_image_file: File | null;
        terminos_visible: boolean;
        terminos_label: string;
        terminos_subtitle: string;
        terminos_content: string;
        privacidad_visible: boolean;
        privacidad_label: string;
        privacidad_subtitle: string;
        privacidad_content: string;
        contacto_visible: boolean;
        contacto_label: string;
        contacto_subtitle: string;
        contacto_content: string;
    };
    telegram_login_bot_name: string;
    telegram_login_bot_token: string;
    telegram_login_redirect_uri: string;
    apk: {
        download_visible: boolean;
        east: {
            title: string;
            subtitle: string;
            file: string;
            file_file: File | null;
            photos_count: number;
            photo_1: { url: string; file: File | null };
            photo_2: { url: string; file: File | null };
            photo_3: { url: string; file: File | null };
            photo_4: { url: string; file: File | null };
            photo_5: { url: string; file: File | null };
        };
        repartidor: {
            title: string;
            subtitle: string;
            file: string;
            file_file: File | null;
            photos_count: number;
            photo_1: { url: string; file: File | null };
            photo_2: { url: string; file: File | null };
            photo_3: { url: string; file: File | null };
            photo_4: { url: string; file: File | null };
            photo_5: { url: string; file: File | null };
        };
    };
}

const defaultHero = {
    titulo: 'Gestiona tu negocio como un experto',
    subtitulo:
        'La plataforma todo-en-uno que necesitas para hacer crecer tu empresa. Desde inventario hasta facturación, todo en un solo lugar.',
    boton_principal: 'Comenzar gratis',
    boton_secundario: 'Ver demo',
    badge: '¡Nuevo! IA integrada para predicción de inventario',
};

const defaultCaracteristicas: Caracteristica[] = [
    {
        icono: '📊',
        titulo: 'Dashboard Inteligente',
        descripcion:
            'Visualiza tus métricas en tiempo real con gráficos interactivos',
    },
    {
        icono: '👥',
        titulo: 'Gestión de Clientes',
        descripcion:
            'CRM completo para gestionar prospectos, oportunidades y clientes',
    },
    {
        icono: '📦',
        titulo: 'Control de Inventario',
        descripcion:
            'Gestiona tu stock con alertas automáticas y múltiples almacenes',
    },
    {
        icono: '💰',
        titulo: 'Facturación Electrónica',
        descripcion: 'Emite facturas, cotizaciones y gestiona tu tesorería',
    },
    {
        icono: '📈',
        titulo: 'Reportes Avanzados',
        descripcion: 'Toma decisiones basadas en datos con análisis detallados',
    },
    {
        icono: '🔗',
        titulo: 'Integraciones',
        descripcion: 'Conecta con pasarelas de pago, envíos y más',
    },
];

const defaultPlanes: Plan[] = [
    {
        nombre: 'Gratuito',
        precio: '$0',
        periodo: '/mes',
        descripcion: 'Perfecto para comenzar',
        popular: false,
        caracteristicas: [
            'Hasta 10 clientes',
            'Gestión básica de inventario',
            '1 usuario administrador',
            'Reportes simples',
            'Soporte por email',
        ],
    },
    {
        nombre: 'Vendedor Independiente',
        precio: '$29',
        periodo: '/mes',
        descripcion: 'Para vendedores individuales',
        popular: false,
        caracteristicas: [
            'Hasta 100 clientes',
            'Gestión completa de inventario',
            '3 usuarios',
            'Facturación electrónica',
            'Reportes avanzados',
            'Soporte prioritario',
        ],
    },
    {
        nombre: 'Premium',
        precio: '$99',
        periodo: '/mes',
        descripcion: 'Para pequeñas empresas',
        popular: true,
        caracteristicas: [
            'Clientes ilimitados',
            'Gestión de proveedores',
            '10 usuarios',
            'Facturación electrónica completa',
            'Reportes detallados',
            'Múltiples almacenes',
            'Integraciones',
            'Soporte por chat',
        ],
    },
    {
        nombre: 'Enterprise',
        precio: '$299',
        periodo: '/mes',
        descripcion: 'Para empresas en crecimiento',
        popular: false,
        caracteristicas: [
            'Todo del plan Premium',
            'Usuarios ilimitados',
            'Múltiples sucursales',
            'Gestión de empleados',
            'Control de acceso avanzado',
            'Auditoría completa',
            'Personalización completa',
            'Soporte telefónico',
        ],
    },
    {
        nombre: 'Corporativo',
        precio: 'Custom',
        periodo: '',
        descripcion: 'Para grandes organizaciones',
        popular: false,
        caracteristicas: [
            'Todo del plan Enterprise',
            'Servidor dedicado',
            '部署 local',
            'Personalización de marca',
            'Capacitación dedicada',
            'Gerente de cuenta',
            'SLA garantizado',
            'Soporte 24/7',
        ],
    },
];

const defaultCta = {
    titulo: '¿Listo para transformar tu negocio?',
    descripcion: 'Únete a miles de empresas que ya están creciendo con GrowERP',
    boton: 'Crear cuenta gratis',
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Configuración Web', href: '/configuracion-web' },
];

const apkGroups = ['east', 'repartidor'] as const;

const iconos = [
    '📊',
    '👥',
    '📦',
    '💰',
    '📈',
    '🔗',
    '🏭',
    '🚚',
    '🛒',
    '⚙️',
    '📋',
    '💼',
    '🎯',
    '✅',
    '⭐',
    '🚀',
];

function ImageUploadField({
    label,
    currentUrl,
    urlValue,
    onUrlChange,
    onFileChange,
    accept = 'image/*',
    hint,
}: {
    label: string;
    currentUrl: string | null;
    urlValue: string;
    onUrlChange: (v: string) => void;
    onFileChange: (file: File | null) => void;
    accept?: string;
    hint?: string;
}) {
    const [mode, setMode] = useState<'url' | 'file'>('url');
    const [preview, setPreview] = useState<string | null>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const displaySrc = preview || urlValue || currentUrl || null;

    const handleFile = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        if (file) {
            const reader = new FileReader();
            reader.onloadend = () => {
                setPreview(reader.result as string);
            };
            reader.readAsDataURL(file);
            onFileChange(file);
        }
    };

    const clearFile = () => {
        setPreview(null);
        onFileChange(null);
        if (fileRef.current) fileRef.current.value = '';
    };

    return (
        <div className="space-y-3">
            <Label>{label}</Label>
            {displaySrc && (
                <div className="relative w-fit rounded-xl border bg-muted/30 p-2">
                    <img
                        src={displaySrc}
                        alt={label}
                        className="h-16 max-w-[200px] rounded-lg object-contain"
                        onError={(e) => {
                            (e.target as HTMLImageElement).style.display =
                                'none';
                        }}
                    />
                    {preview && (
                        <button
                            type="button"
                            onClick={clearFile}
                            className="absolute -top-2 -right-2 rounded-full bg-destructive p-0.5 text-white shadow-md hover:bg-destructive/80"
                        >
                            <X className="h-3 w-3" />
                        </button>
                    )}
                </div>
            )}
            <div className="flex w-fit overflow-hidden rounded-xl border bg-muted/30">
                <button
                    type="button"
                    onClick={() => setMode('url')}
                    className={`flex items-center gap-1.5 px-4 py-2 text-xs font-semibold transition-all ${mode === 'url' ? 'bg-background text-primary shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                >
                    <LinkIcon className="h-3 w-3" /> URL
                </button>
                <button
                    type="button"
                    onClick={() => setMode('file')}
                    className={`flex items-center gap-1.5 px-4 py-2 text-xs font-semibold transition-all ${mode === 'file' ? 'bg-background text-primary shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                >
                    <Upload className="h-3 w-3" /> Archivo
                </button>
            </div>
            {mode === 'url' ? (
                <div className="space-y-1">
                    <Input
                        value={urlValue}
                        onChange={(e) => onUrlChange(e.target.value)}
                        placeholder="https://ejemplo.com/logo.png o /storage/..."
                    />
                    {hint && (
                        <p className="text-xs text-muted-foreground">{hint}</p>
                    )}
                </div>
            ) : (
                <div>
                    <label
                        htmlFor={`file-${label}`}
                        className="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-border bg-muted/20 px-6 py-8 text-center transition-all hover:border-primary/50 hover:bg-primary/5"
                    >
                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <ImageIcon className="h-5 w-5" />
                        </div>
                        <div>
                            <p className="text-sm font-semibold text-foreground">
                                {preview
                                    ? 'Cambiar archivo'
                                    : 'Haz clic para subir'}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {accept.includes('ico')
                                    ? 'PNG, ICO, SVG · máx 512 KB'
                                    : 'PNG, JPG, SVG, WebP · máx 2 MB'}
                            </p>
                        </div>
                        <input
                            id={`file-${label}`}
                            ref={fileRef}
                            type="file"
                            accept={accept}
                            className="hidden"
                            onChange={handleFile}
                        />
                    </label>
                </div>
            )}
        </div>
    );
}

import type { Country } from './CountriesTab';
import CountriesTab from './CountriesTab';
import SubscriptionCouponsTab, {
    SubscriptionCouponsSkeleton,
    type SubscriptionCoupon,
} from './SubscriptionCouponsTab';

export default function Index({
    settings,
    templates,
    logs = [],
    onlineUsers = [],
    countries = [],
    subscriptionCoupons = null,
    availablePermissions = [],
    theme,
    themePresets = [],
}: {
    settings: WebSetting;
    templates?: any[];
    logs?: any[];
    onlineUsers?: any[];
    countries?: Country[];
    subscriptionCoupons?: SubscriptionCoupon[] | null;
    availablePermissions?: string[];
    theme?: {
        primary: string;
        secondary: string;
        accent: string;
    };
    themePresets?: ThemePreset[];
}) {
    const { hasPermission, hasRole } = usePermissions();
    const isMaster = hasRole('Master');
    const canAccess = hasPermission('admin.web-settings.viewAny');
    const isN8nAllowed = hasPermission([
        'admin.web-settings.viewAny',
        'admin.web-settings.edit',
    ]);
    const whatsappForm = useForm({
        whatsapp_contact_url: settings.whatsapp_contact_url ?? '',
    });
    const whatsappContact = whatsappForm.data.whatsapp_contact_url.trim();
    const whatsappContactIsValid =
        /^https:\/\/wa\.me\/[1-9][0-9]{7,14}\/?$/.test(whatsappContact);
    const { data, setData, post, processing, transform, errors } = useForm<FormFields>({
        _method: 'PUT',
        app_name: settings.app_name || '',
        app_logo: settings.app_logo || '',
        app_logo_file: null as File | null,
        app_favicon: settings.app_favicon || '',
        app_favicon_file: null as File | null,
        app_title: settings.app_title || '',
        app_description: settings.app_description || '',
        app_keywords: settings.app_keywords || '',
        app_author: settings.app_author || '',
        theme_preset: settings.theme_preset || 'emerald',
        primary_color: theme?.primary || settings.primary_color || '#059669',
        secondary_color:
            theme?.secondary || settings.secondary_color || '#10B981',
        accent_color: theme?.accent || settings.accent_color || '#34D399',
        timezone: settings.timezone || 'America/Lima',
        locale: settings.locale || 'es',
        currency: settings.currency || 'PEN',
        currency_symbol: settings.currency_symbol || 'S/',
        maintenance_mode: settings.maintenance_mode || false,
        hero: settings.hero_titulo
            ? {
                  titulo: settings.hero_titulo,
                  subtitulo: settings.hero_subtitulo || '',
                  boton_principal: settings.hero_boton_principal || '',
                  boton_secundario: settings.hero_boton_secundario || '',
                  badge: settings.hero_boton_principal
                      ? settings.hero_badge || ''
                      : '',
              }
            : defaultHero,
        caracteristicas: settings.caracteristicas || defaultCaracteristicas,
        planes: settings.planes || defaultPlanes,
        cta: settings.cta_titulo
            ? {
                  titulo: settings.cta_titulo,
                  descripcion: settings.cta_descripcion || '',
                  boton: settings.cta_boton || '',
              }
            : defaultCta,
        nav: {
            app_brand_visible: settings.nav_app_brand_visible ?? true,
            quienes_somos_visible: settings.nav_quienes_somos_visible ?? true,
            quienes_somos_label: settings.nav_quienes_somos_label || '',
            quienes_somos_subtitle: settings.nav_quienes_somos_subtitle || '',
            quienes_somos_content: settings.nav_quienes_somos_content || '',
            quienes_somos_image: settings.nav_quienes_somos_image || '',
            quienes_somos_image_file: null as File | null,
            feedback_visible: settings.nav_feedback_visible ?? true,
            feedback_label: settings.nav_feedback_label || '',
            feedback_subtitle: settings.nav_feedback_subtitle || '',
            feedback_content: settings.nav_feedback_content || '',
            feedback_image: settings.nav_feedback_image || '',
            feedback_image_file: null as File | null,
            fundacion_visible: settings.nav_fundacion_visible ?? true,
            fundacion_label: settings.nav_fundacion_label || '',
            fundacion_subtitle: settings.nav_fundacion_subtitle || '',
            fundacion_content: settings.nav_fundacion_content || '',
            fundacion_image: settings.nav_fundacion_image || '',
            fundacion_image_file: null as File | null,
            terminos_visible: settings.web_terminos_visible ?? true,
            terminos_label: settings.web_terminos_label || '',
            terminos_subtitle: settings.web_terminos_subtitle || '',
            terminos_content: settings.web_terminos_content || '',
            privacidad_visible: settings.web_privacidad_visible ?? true,
            privacidad_label: settings.web_privacidad_label || '',
            privacidad_subtitle: settings.web_privacidad_subtitle || '',
            privacidad_content: settings.web_privacidad_content || '',
            contacto_visible: settings.web_contacto_visible ?? true,
            contacto_label: settings.web_contacto_label || '',
            contacto_subtitle: settings.web_contacto_subtitle || '',
            contacto_content: settings.web_contacto_content || '',
        },
        telegram_login_bot_name: settings.telegram_login_bot_name || '',
        telegram_login_bot_token: settings.telegram_login_bot_token || '',
        telegram_login_redirect_uri: settings.telegram_login_redirect_uri || '',
        apk: {
            download_visible: settings.apk_download_visible || false,
            east: {
                title: settings.apk_east_title || 'Descargar App RedCliente',
                subtitle: settings.apk_east_subtitle || 'Lleva tu negocio en el bolsillo con nuestra app para clientes.',
                file: settings.apk_east_file || '',
                file_file: null as File | null,
                photos_count: settings.apk_east_photos_count ?? 3,
                photo_1: { url: settings.apk_east_photo_1 || '', file: null as File | null },
                photo_2: { url: settings.apk_east_photo_2 || '', file: null as File | null },
                photo_3: { url: settings.apk_east_photo_3 || '', file: null as File | null },
                photo_4: { url: settings.apk_east_photo_4 || '', file: null as File | null },
                photo_5: { url: settings.apk_east_photo_5 || '', file: null as File | null },
            },
            repartidor: {
                title: settings.apk_repartidor_title || 'Descargar App Repartidores',
                subtitle: settings.apk_repartidor_subtitle || 'Gestiona tus repartos con nuestra app para repartidores.',
                file: settings.apk_repartidor_file || '',
                file_file: null as File | null,
                photos_count: settings.apk_repartidor_photos_count ?? 3,
                photo_1: { url: settings.apk_repartidor_photo_1 || '', file: null as File | null },
                photo_2: { url: settings.apk_repartidor_photo_2 || '', file: null as File | null },
                photo_3: { url: settings.apk_repartidor_photo_3 || '', file: null as File | null },
                photo_4: { url: settings.apk_repartidor_photo_4 || '', file: null as File | null },
                photo_5: { url: settings.apk_repartidor_photo_5 || '', file: null as File | null },
            },
        },
    });

    const [activeSection, setActiveSection] = useState('general');
    const [testingTelegramLogin, setTestingTelegramLogin] = useState(false);
    const [disconnectingTelegramLogin, setDisconnectingTelegramLogin] =
        useState(false);

    const [n8nConfig, setN8nConfig] = useState({
        provider: 'n8n',
        base_url: '',
        webhook_url: '',
        telegram_proxy_url: '',
        api_key: '',
        is_active: true,
    });
    const [n8nLoaded, setN8nLoaded] = useState(false);
    const [viewMode, setViewMode] = useState<'table' | 'cards'>('table');
    const [testingN8n, setTestingN8n] = useState(false);
    const [savingN8n, setSavingN8n] = useState(false);

    useEffect(() => {
        if (activeSection === 'n8n' && !n8nLoaded) {
            axios
                .get('/api/system-integrations/n8n')
                .then((res) => {
                    const data = res.data?.data ?? res.data;
                    setN8nConfig({
                        provider: 'n8n',
                        base_url: data.base_url || '',
                        webhook_url: data.webhook_url || '',
                        telegram_proxy_url: data.telegram_proxy_url || '',
                        api_key: '',
                        is_active: data.is_active ?? true,
                    });
                    setN8nLoaded(true);
                })
                .catch(() => {
                    setN8nLoaded(true);
                });
        }
    }, [activeSection, n8nLoaded]);

    const testTelegramLoginConnection = async () => {
        setTestingTelegramLogin(true);

        if (!data.telegram_login_bot_token || !data.telegram_login_bot_name) {
            toast.error(
                'Completa el token y el username del bot de Telegram Login antes de probar.',
            );
            setTestingTelegramLogin(false);
            return;
        }

        try {
            const response = await axios.post(
                '/web-settings/telegram-login/test',
                {
                    bot_token: data.telegram_login_bot_token,
                    bot_username: data.telegram_login_bot_name,
                },
            );

            if (response.data.success) {
                toast.success(response.data.message);
            } else {
                toast.error(response.data.message);
            }
        } catch (error: any) {
            const msg =
                error.response?.data?.message ||
                'Error al conectar con Telegram';
            toast.error(msg);
        } finally {
            setTestingTelegramLogin(false);
        }
    };

    const disconnectTelegramLogin = async () => {
        if (
            !window.confirm(
                '¿Estás seguro de que deseas desvincular el bot de Telegram Login? Se eliminarán las credenciales guardadas y se desactivará el inicio de sesión con Telegram.',
            )
        ) {
            return;
        }

        setDisconnectingTelegramLogin(true);

        try {
            const response = await axios.post(
                '/web-settings/telegram-login/disconnect',
            );

            if (response.data.success) {
                setData('telegram_login_bot_name', '');
                setData('telegram_login_bot_token', '');
                setData('telegram_login_redirect_uri', '');
                toast.success(response.data.message);
            } else {
                toast.error(response.data.message);
            }
        } catch (error: any) {
            const msg =
                error.response?.data?.message ||
                'Error al desvincular el bot de Telegram';
            toast.error(msg);
        } finally {
            setDisconnectingTelegramLogin(false);
        }
    };

    const addCaracteristica = () => {
        setData('caracteristicas', [
            ...data.caracteristicas!,
            {
                icono: '📊',
                titulo: 'Nueva característica',
                descripcion: 'Descripción',
            },
        ]);
    };

    const removeCaracteristica = (index: number) => {
        const newCaract = [...data.caracteristicas!];
        newCaract.splice(index, 1);
        setData('caracteristicas', newCaract);
    };

    const updateCaracteristica = (
        index: number,
        field: keyof Caracteristica,
        value: string,
    ) => {
        const newCaract = [...data.caracteristicas!];
        newCaract[index] = { ...newCaract[index], [field]: value };
        setData('caracteristicas', newCaract);
    };

    const addPlanCaracteristica = (planIndex: number) => {
        const newPlanes = [...data.planes!];
        newPlanes[planIndex].caracteristicas.push('Nueva característica');
        setData('planes', newPlanes);
    };

    const removePlanCaracteristica = (
        planIndex: number,
        caractIndex: number,
    ) => {
        const newPlanes = [...data.planes!];
        newPlanes[planIndex].caracteristicas.splice(caractIndex, 1);
        setData('planes', newPlanes);
    };

    const updatePlanCaracteristica = (
        planIndex: number,
        caractIndex: number,
        value: string,
    ) => {
        const newPlanes = [...data.planes!];
        newPlanes[planIndex].caracteristicas[caractIndex] = value;
        setData('planes', newPlanes);
    };

    const addPlan = () => {
        setData('planes', [
            ...data.planes!,
            {
                nombre: 'Nuevo Plan',
                precio: '$0',
                periodo: '/mes',
                duracion_valor: 1,
                duracion_unidad: 'months',
                descripcion: 'Descripción del plan',
                popular: false,
                caracteristicas: ['Característica 1'],
                permisos: [],
            },
        ]);
    };

    const toggleApkDownloadVisible = () => {
        setData('apk', { ...data.apk!, download_visible: !data.apk!.download_visible });
    };

    const updateApkScalar = (
        group: 'east' | 'repartidor',
        field: 'title' | 'subtitle' | 'file' | 'photos_count',
        value: string | number,
    ) => {
        setData('apk', {
            ...data.apk!,
            [group]: { ...data.apk![group], [field]: value },
        });
    };

    const updateApkPhotoUrl = (
        group: 'east' | 'repartidor',
        index: number,
        value: string,
    ) => {
        const photos = data.apk![group] as unknown as Record<string, { url: string; file: File | null }>;
        setData('apk', {
            ...data.apk!,
            [group]: {
                ...data.apk![group],
                [`photo_${index}`]: {
                    ...photos[`photo_${index}`],
                    url: value,
                },
            },
        });
    };

    const updateApkPhotoFile = (
        group: 'east' | 'repartidor',
        index: number,
        file: File | null,
    ) => {
        const photos = data.apk![group] as unknown as Record<string, { url: string; file: File | null }>;
        setData('apk', {
            ...data.apk!,
            [group]: {
                ...data.apk![group],
                [`photo_${index}`]: {
                    ...photos[`photo_${index}`],
                    file,
                },
            },
        });
    };

    const updateApkFileUpload = (group: 'east' | 'repartidor', file: File | null) => {
        setData('apk', {
            ...data.apk!,
            [group]: { ...data.apk![group], file_file: file },
        });
    };

    const apkFileLabel = (group: 'east' | 'repartidor') =>
        group === 'east' ? 'APK clientes (east)' : 'APK repartidores';

    const apkPhotoPlaceholder = (group: 'east' | 'repartidor') =>
        group === 'east'
            ? 'Captura de pantalla de la app para clientes'
            : 'Captura de pantalla de la app para repartidores';

    const [permissionFilter, setPermissionFilter] = useState('');

    const togglePlanPermission = (planIndex: number, permission: string) => {
        const newPlanes = data.planes!.map((p, i) => {
            if (i !== planIndex) return p;
            const current = p.permisos ?? [];
            const exists = current.includes(permission);
            return {
                ...p,
                permisos: exists
                    ? current.filter((item) => item !== permission)
                    : [...current, permission],
            };
        });
        setData('planes', newPlanes);
    };

    const setPlanPermissions = (planIndex: number, permissions: string[]) => {
        const newPlanes = data.planes!.map((p, i) =>
            i === planIndex ? { ...p, permisos: permissions } : p,
        );
        setData('planes', newPlanes);
    };

    const removePlan = (index: number) => {
        const newPlanes = [...data.planes!];
        newPlanes.splice(index, 1);
        setData('planes', newPlanes);
    };

    const applyThemePreset = (preset: ThemePreset) => {
        setData('theme_preset', preset.id);
        setData('primary_color', preset.primary);
        setData('secondary_color', preset.secondary);
        setData('accent_color', preset.accent);
    };

    const updateThemeColor = (key: ThemeColorKey, value: string) => {
        setData(key, value);
        setData('theme_preset', 'custom');
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        const pagesOnly = activeSection === 'pages';
        transform((form) =>
            pagesOnly
                ? { nav: form.nav, ...(isMaster ? { apk: form.apk } : {}) }
                : form,
        );
        post(
            pagesOnly ? updatePages.url() : updateWebSettings.url(settings.id),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        pagesOnly
                            ? 'Páginas guardadas.'
                            : 'Configuración guardada.',
                    ),
            },
        );
    };

    const sections = [
        { id: 'general', label: 'Configuración', icon: '⚙️' },
        { id: 'hero', label: 'Hero', icon: '🎯' },
        { id: 'caracteristicas', label: 'Características', icon: '✨' },
        { id: 'planes', label: 'Planes', icon: '💰' },
        { id: 'global-payments', label: 'Pagos Globales', icon: '💳' },
        { id: 'gateways', label: 'Gateways', icon: '🏦' },
        { id: 'marketplace', label: 'Marketplace', icon: '💰' },
        { id: 'wallets', label: 'Billeteras', icon: '👛' },
        { id: 'webhooks', label: 'Webhooks', icon: '🔔' },
        { id: 'cta', label: 'CTA Final', icon: '📢' },
        { id: 'pages', label: 'Páginas', icon: '📄' },
        { id: 'email-marketing', label: 'Email Marketing', icon: '📧' },
        { id: 'social', label: 'Redes Sociales', icon: '🔗' },
        { id: 'financial-automations', label: 'Auto. Financieras', icon: '⚡' },
        { id: 'countries', label: 'Países', icon: '🌎' },
        { id: 'logs', label: 'Logs', icon: '📋' },
        {
            id: 'solicitudes-repartidores',
            label: 'Solicitudes Repartidores',
            icon: '🚚',
        },
        ...(isN8nAllowed ? [{ id: 'n8n', label: 'n8n', icon: '⚡' }] : []),
    ];

    if (!canAccess) {
        return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <div className="flex items-center justify-center py-12">
                    <p className="text-muted-foreground">
                        No tienes permiso para acceder a esta página.
                    </p>
                </div>
            </AppLayout>
        );
    }

    return (
        <>
            <Head title="Configuración Web" />
            <AppLayout breadcrumbs={breadcrumbs}>
                <div className="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-4 p-3 sm:gap-6 sm:p-6">
                    <div className="flex min-w-0 flex-col gap-4 2xl:flex-row 2xl:items-center 2xl:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                Configuración de Página de Inicio
                            </h1>
                            <p className="text-muted-foreground">
                                Personaliza el contenido de la página de inicio
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {hasRole(['Master', 'Super Admin']) && (
                                <Button variant="outline" asChild>
                                    <Link href={maintenanceIndex()}>
                                        <ServerCog className="h-4 w-4" />
                                        Mantenimiento
                                    </Link>
                                </Button>
                            )}

                            <a
                                href="/configuracion-web/servidor"
                                className="inline-flex items-center gap-2 rounded-md border border-input bg-background px-4 py-2 text-sm font-medium shadow-xs transition-colors hover:bg-accent hover:text-accent-foreground"
                            >
                                <ServerCog className="h-4 w-4" />
                                Servidor y Base de Datos
                            </a>

                            <Button
                                type="submit"
                                form="config-form"
                                disabled={processing}
                                className="px-8"
                            >
                                {processing
                                    ? 'Guardando...'
                                    : 'Guardar Cambios'}
                            </Button>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {sections.map((s) => (
                            <Button
                                key={s.id}
                                variant={
                                    activeSection === s.id
                                        ? 'default'
                                        : 'outline'
                                }
                                size="sm"
                                onClick={() => setActiveSection(s.id)}
                            >
                                <span className="mr-1">{s.icon}</span> {s.label}
                            </Button>
                        ))}
                        {hasPermission('admin.web-settings.edit') && (
                            <Button asChild variant="outline" size="sm">
                                <a href={soundSettings.url()}>
                                    <span className="mr-1">🔊</span> Sonidos
                                </a>
                            </Button>
                        )}
                    </div>

                    <form id="config-form" onSubmit={handleSubmit}>
                        {Object.keys(errors).length > 0 && (
                            <ul
                                role="alert"
                                className="mb-4 list-disc space-y-1 rounded-md border border-destructive/40 p-3 pl-8 text-sm text-destructive"
                            >
                                {Object.entries(errors).map(
                                    ([field, error]) => (
                                        <li key={field}>{error}</li>
                                    ),
                                )}
                            </ul>
                        )}
                        {activeSection === 'general' && (
                            <div className="grid gap-6 md:grid-cols-2">
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Configuración SEO</CardTitle>
                                        <CardDescription>
                                            Datos para SEO y Configuracion web
                                        </CardDescription>
                                        <CardDescription>
                                            Nombre y descripción
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="space-y-2">
                                            <Label>Nombre del Sitio *</Label>
                                            <Input
                                                value={data.app_name}
                                                onChange={(e) =>
                                                    setData(
                                                        'app_name',
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label>Título (Meta) *</Label>
                                            <Input
                                                value={data.app_title}
                                                onChange={(e) =>
                                                    setData(
                                                        'app_title',
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label>Descripción (Meta)</Label>
                                            <Input
                                                value={data.app_description}
                                                onChange={(e) =>
                                                    setData(
                                                        'app_description',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label>Palabras Clave</Label>
                                            <Input
                                                value={data.app_keywords}
                                                onChange={(e) =>
                                                    setData(
                                                        'app_keywords',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="erp, gestión, empresa"
                                            />
                                        </div>
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Recursos</CardTitle>
                                        <CardDescription>
                                            Logo y favicon
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-6">
                                        <ImageUploadField
                                            label="Logo"
                                            currentUrl={settings.app_logo}
                                            urlValue={data.app_logo}
                                            onUrlChange={(v) =>
                                                setData('app_logo', v)
                                            }
                                            onFileChange={(f) =>
                                                setData('app_logo_file', f)
                                            }
                                            accept="image/png,image/jpeg,image/svg+xml,image/webp"
                                        />
                                        <ImageUploadField
                                            label="Favicon"
                                            currentUrl={settings.app_favicon}
                                            urlValue={data.app_favicon}
                                            onUrlChange={(v) =>
                                                setData('app_favicon', v)
                                            }
                                            onFileChange={(f) =>
                                                setData('app_favicon_file', f)
                                            }
                                            accept="image/x-icon,image/png"
                                            hint="Se muestra en la pestaña del navegador"
                                        />
                                    </CardContent>
                                </Card>
                                <Card className="md:col-span-2">
                                    <CardHeader>
                                        <CardTitle>
                                            Paleta de Colores Institucional /
                                            Tema Visual
                                        </CardTitle>
                                        <CardDescription>
                                            Define los colores primario,
                                            secundario y de acento que se
                                            aplican en la web pública y en todo
                                            el sistema.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-6">
                                        <div className="space-y-3">
                                            <Label>Temas predefinidos</Label>
                                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                {themePresets.map((preset) => (
                                                    <button
                                                        key={preset.id}
                                                        type="button"
                                                        onClick={() =>
                                                            applyThemePreset(
                                                                preset,
                                                            )
                                                        }
                                                        className={cn(
                                                            'rounded-lg border p-3 text-left transition',
                                                            data.theme_preset ===
                                                                preset.id
                                                                ? 'border-primary ring-2 ring-primary/30'
                                                                : 'border-border hover:border-primary/50',
                                                        )}
                                                    >
                                                        <div className="flex items-center gap-1.5">
                                                            <span
                                                                className="h-6 w-6 rounded-full border border-black/10"
                                                                style={{
                                                                    backgroundColor:
                                                                        preset.primary,
                                                                }}
                                                            />
                                                            <span
                                                                className="h-6 w-6 rounded-full border border-black/10"
                                                                style={{
                                                                    backgroundColor:
                                                                        preset.secondary,
                                                                }}
                                                            />
                                                            <span
                                                                className="h-6 w-6 rounded-full border border-black/10"
                                                                style={{
                                                                    backgroundColor:
                                                                        preset.accent,
                                                                }}
                                                            />
                                                        </div>
                                                        <span className="mt-2 block text-sm font-medium">
                                                            {preset.label}
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-3">
                                            {themeColorFields.map((field) => (
                                                <div
                                                    key={field.key}
                                                    className="space-y-2"
                                                >
                                                    <Label>{field.label}</Label>
                                                    <div className="flex items-center gap-2">
                                                        <input
                                                            type="color"
                                                            value={
                                                                data[field.key]
                                                            }
                                                            onChange={(e) =>
                                                                updateThemeColor(
                                                                    field.key,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="h-10 w-12 cursor-pointer rounded-md border border-input bg-background p-1"
                                                        />
                                                        <Input
                                                            value={
                                                                data[field.key]
                                                            }
                                                            onChange={(e) =>
                                                                updateThemeColor(
                                                                    field.key,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            maxLength={7}
                                                            placeholder="#059669"
                                                        />
                                                    </div>
                                                    <p className="text-xs text-muted-foreground">
                                                        {field.description}
                                                    </p>
                                                </div>
                                            ))}
                                        </div>

                                        <div
                                            className="rounded-lg border p-4"
                                            style={{
                                                borderColor: data.primary_color,
                                            }}
                                        >
                                            <p className="mb-3 text-xs font-medium text-muted-foreground uppercase">
                                                Vista previa
                                            </p>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span
                                                    className="rounded-md px-3 py-1.5 text-sm font-medium text-white"
                                                    style={{
                                                        backgroundColor:
                                                            data.primary_color,
                                                    }}
                                                >
                                                    Primario
                                                </span>
                                                <span
                                                    className="rounded-md px-3 py-1.5 text-sm font-medium text-slate-900"
                                                    style={{
                                                        backgroundColor:
                                                            data.secondary_color,
                                                    }}
                                                >
                                                    Secundario
                                                </span>
                                                <span
                                                    className="rounded-md px-3 py-1.5 text-sm font-medium text-slate-900"
                                                    style={{
                                                        backgroundColor:
                                                            data.accent_color,
                                                    }}
                                                >
                                                    Acento
                                                </span>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            </div>
                        )}

                        {activeSection === 'hero' && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Sección Hero</CardTitle>
                                    <CardDescription>
                                        La sección principal de la página de
                                        inicio
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="space-y-2">
                                        <Label>
                                            Badge (texto pequeño arriba del
                                            título)
                                        </Label>
                                        <Input
                                            value={data.hero?.badge}
                                            onChange={(e) =>
                                                setData('hero', {
                                                    ...data.hero!,
                                                    badge: e.target.value,
                                                })
                                            }
                                            placeholder="¡Nuevo! IA integrada..."
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Título Principal *</Label>
                                        <Input
                                            value={data.hero?.titulo}
                                            onChange={(e) =>
                                                setData('hero', {
                                                    ...data.hero!,
                                                    titulo: e.target.value,
                                                })
                                            }
                                            placeholder="Gestiona tu negocio..."
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Subtítulo</Label>
                                        <Input
                                            value={data.hero?.subtitulo}
                                            onChange={(e) =>
                                                setData('hero', {
                                                    ...data.hero!,
                                                    subtitulo: e.target.value,
                                                })
                                            }
                                            placeholder="La plataforma todo-en-uno..."
                                        />
                                    </div>
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2 md:gap-4">
                                        <div className="space-y-2">
                                            <Label>Botón Principal</Label>
                                            <Input
                                                value={
                                                    data.hero?.boton_principal
                                                }
                                                onChange={(e) =>
                                                    setData('hero', {
                                                        ...data.hero!,
                                                        boton_principal:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="Comenzar gratis"
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label>Botón Secundario</Label>
                                            <Input
                                                value={
                                                    data.hero?.boton_secundario
                                                }
                                                onChange={(e) =>
                                                    setData('hero', {
                                                        ...data.hero!,
                                                        boton_secundario:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="Ver demo"
                                            />
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        {activeSection === 'caracteristicas' && (
                            <Card>
                                <CardHeader className="flex flex-row items-center justify-between">
                                    <div>
                                        <CardTitle>Características</CardTitle>
                                        <CardDescription>
                                            Las características que se muestran
                                            en la página
                                        </CardDescription>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={addCaracteristica}
                                    >
                                        <Plus className="mr-1 h-4 w-4" />{' '}
                                        Agregar
                                    </Button>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {data.caracteristicas?.map(
                                        (caract, index) => (
                                            <div
                                                key={index}
                                                className="flex items-start gap-3 rounded-lg border bg-muted/20 p-4"
                                            >
                                                <div className="flex flex-col gap-2">
                                                    <Label className="text-xs">
                                                        Icono
                                                    </Label>
                                                    <select
                                                        value={caract.icono}
                                                        onChange={(e) =>
                                                            updateCaracteristica(
                                                                index,
                                                                'icono',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-10 rounded-md border bg-background px-2 text-lg"
                                                    >
                                                        {iconos.map((icon) => (
                                                            <option
                                                                key={icon}
                                                                value={icon}
                                                            >
                                                                {icon}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div className="flex-1 space-y-2">
                                                    <Label className="text-xs">
                                                        Título
                                                    </Label>
                                                    <Input
                                                        value={caract.titulo}
                                                        onChange={(e) =>
                                                            updateCaracteristica(
                                                                index,
                                                                'titulo',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="flex-1 space-y-2">
                                                    <Label className="text-xs">
                                                        Descripción
                                                    </Label>
                                                    <Input
                                                        value={
                                                            caract.descripcion
                                                        }
                                                        onChange={(e) =>
                                                            updateCaracteristica(
                                                                index,
                                                                'descripcion',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive"
                                                    onClick={() =>
                                                        removeCaracteristica(
                                                            index,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        ),
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {activeSection === 'planes' && (
                            <div className="space-y-4">
                                <div className="flex justify-end">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={addPlan}
                                    >
                                        <Plus className="mr-1 h-4 w-4" />{' '}
                                        Agregar Plan
                                    </Button>
                                </div>
                                {data.planes?.map((plan, planIndex) => (
                                    <Card key={planIndex}>
                                        <CardHeader className="pb-4">
                                            <div className="flex items-center justify-between">
                                                <div className="flex items-center gap-3">
                                                    <Input
                                                        value={plan.nombre}
                                                        onChange={(e) => {
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  nombre: e
                                                                                      .target
                                                                                      .value,
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                        className="w-48 font-bold"
                                                        placeholder="Nombre del plan"
                                                    />
                                                    <Checkbox
                                                        checked={plan.popular}
                                                        onCheckedChange={(
                                                            checked,
                                                        ) => {
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  popular:
                                                                                      Boolean(
                                                                                          checked,
                                                                                      ),
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                        id={`popular-${planIndex}`}
                                                    />
                                                    <Label
                                                        htmlFor={`popular-${planIndex}`}
                                                        className="text-sm"
                                                    >
                                                        Popular
                                                    </Label>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive"
                                                    onClick={() =>
                                                        removePlan(planIndex)
                                                    }
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                                <div className="space-y-2">
                                                    <Label className="text-xs">
                                                        Precio
                                                    </Label>
                                                    <Input
                                                        value={plan.precio}
                                                        onChange={(e) => {
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  precio: e
                                                                                      .target
                                                                                      .value,
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                        placeholder="$99"
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label className="text-xs">
                                                        Período
                                                    </Label>
                                                    <Input
                                                        value={plan.periodo}
                                                        onChange={(e) => {
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  periodo:
                                                                                      e
                                                                                          .target
                                                                                          .value,
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                        placeholder="/mes"
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label className="text-xs">
                                                        Descripción
                                                    </Label>
                                                    <Input
                                                        value={plan.descripcion}
                                                        onChange={(e) => {
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  descripcion:
                                                                                      e
                                                                                          .target
                                                                                          .value,
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                        placeholder="Para pequeñas empresas"
                                                    />
                                                </div>
                                            </div>
                                            <div className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/30 p-3 sm:grid-cols-2">
                                                <div className="space-y-2">
                                                    <Label className="text-xs">
                                                        Tiempo de suscripción
                                                        (cantidad)
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        min={1}
                                                        max={3650}
                                                        value={
                                                            plan.duracion_valor ??
                                                            1
                                                        }
                                                        onChange={(e) => {
                                                            const value =
                                                                Math.max(
                                                                    1,
                                                                    Number(
                                                                        e.target
                                                                            .value,
                                                                    ) || 1,
                                                                );
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  duracion_valor:
                                                                                      value,
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label className="text-xs">
                                                        Unidad de tiempo
                                                    </Label>
                                                    <select
                                                        value={
                                                            plan.duracion_unidad ??
                                                            'months'
                                                        }
                                                        onChange={(e) => {
                                                            const unidad = e
                                                                .target
                                                                .value as
                                                                | 'days'
                                                                | 'months'
                                                                | 'years';
                                                            const newPlanes =
                                                                data.planes!.map(
                                                                    (p, i) =>
                                                                        i ===
                                                                        planIndex
                                                                            ? {
                                                                                  ...p,
                                                                                  duracion_unidad:
                                                                                      unidad,
                                                                              }
                                                                            : p,
                                                                );
                                                            setData(
                                                                'planes',
                                                                newPlanes,
                                                            );
                                                        }}
                                                        className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                                                    >
                                                        <option value="days">
                                                            Días
                                                        </option>
                                                        <option value="months">
                                                            Meses
                                                        </option>
                                                        <option value="years">
                                                            Años
                                                        </option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div>
                                                <div className="mb-2 flex items-center justify-between">
                                                    <Label className="text-xs">
                                                        Características
                                                    </Label>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            addPlanCaracteristica(
                                                                planIndex,
                                                            )
                                                        }
                                                    >
                                                        <Plus className="mr-1 h-3 w-3" />{' '}
                                                        Agregar
                                                    </Button>
                                                </div>
                                                <div className="space-y-2">
                                                    {plan.caracteristicas.map(
                                                        (
                                                            caract,
                                                            caractIndex,
                                                        ) => (
                                                            <div
                                                                key={
                                                                    caractIndex
                                                                }
                                                                className="flex gap-2"
                                                            >
                                                                <Input
                                                                    value={
                                                                        caract
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updatePlanCaracteristica(
                                                                            planIndex,
                                                                            caractIndex,
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="Característica"
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    className="text-destructive"
                                                                    onClick={() =>
                                                                        removePlanCaracteristica(
                                                                            planIndex,
                                                                            caractIndex,
                                                                        )
                                                                    }
                                                                >
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                            <div className="space-y-3 rounded-lg border p-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <Label className="text-xs font-semibold">
                                                        Permisos asignados al
                                                        plan (
                                                        {plan.permisos
                                                            ?.length ?? 0}
                                                        )
                                                    </Label>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Input
                                                            value={
                                                                permissionFilter
                                                            }
                                                            onChange={(e) =>
                                                                setPermissionFilter(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="Filtrar permisos..."
                                                            className="h-7 w-44 text-xs"
                                                        />
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            className="h-7 text-xs"
                                                            onClick={() => {
                                                                const filtered =
                                                                    availablePermissions.filter(
                                                                        (
                                                                            perm,
                                                                        ) =>
                                                                            perm
                                                                                .toLowerCase()
                                                                                .includes(
                                                                                    permissionFilter.toLowerCase(),
                                                                                ),
                                                                    );
                                                                const merged =
                                                                    Array.from(
                                                                        new Set(
                                                                            [
                                                                                ...(plan.permisos ??
                                                                                    []),
                                                                                ...filtered,
                                                                            ],
                                                                        ),
                                                                    );
                                                                setPlanPermissions(
                                                                    planIndex,
                                                                    merged,
                                                                );
                                                            }}
                                                        >
                                                            Marcar visibles
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-7 text-xs"
                                                            onClick={() =>
                                                                setPlanPermissions(
                                                                    planIndex,
                                                                    [],
                                                                )
                                                            }
                                                        >
                                                            Limpiar
                                                        </Button>
                                                    </div>
                                                </div>
                                                {availablePermissions.length ===
                                                0 ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        No hay permisos
                                                        disponibles.
                                                    </p>
                                                ) : (
                                                    <div className="grid max-h-52 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2 lg:grid-cols-3">
                                                        {availablePermissions
                                                            .filter((perm) =>
                                                                perm
                                                                    .toLowerCase()
                                                                    .includes(
                                                                        permissionFilter.toLowerCase(),
                                                                    ),
                                                            )
                                                            .map((perm) => {
                                                                const checked =
                                                                    (
                                                                        plan.permisos ??
                                                                        []
                                                                    ).includes(
                                                                        perm,
                                                                    );
                                                                const id = `plan-${planIndex}-perm-${perm}`;
                                                                return (
                                                                    <label
                                                                        key={
                                                                            perm
                                                                        }
                                                                        htmlFor={
                                                                            id
                                                                        }
                                                                        className="flex cursor-pointer items-center gap-2 rounded border px-2 py-1.5 text-xs hover:bg-muted/50"
                                                                    >
                                                                        <Checkbox
                                                                            id={
                                                                                id
                                                                            }
                                                                            checked={
                                                                                checked
                                                                            }
                                                                            onCheckedChange={() =>
                                                                                togglePlanPermission(
                                                                                    planIndex,
                                                                                    perm,
                                                                                )
                                                                            }
                                                                        />
                                                                        <span className="truncate font-mono">
                                                                            {
                                                                                perm
                                                                            }
                                                                        </span>
                                                                    </label>
                                                                );
                                                            })}
                                                    </div>
                                                )}
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))}
                                {isMaster && (
                                    <Deferred
                                        data="subscriptionCoupons"
                                        fallback={
                                            <SubscriptionCouponsSkeleton />
                                        }
                                    >
                                        <SubscriptionCouponsTab
                                            coupons={subscriptionCoupons ?? []}
                                        />
                                    </Deferred>
                                )}
                            </div>
                        )}

                        {activeSection === 'global-payments' && (
                            <Suspense
                                fallback={
                                    <Card>
                                        <CardContent className="flex h-64 items-center justify-center">
                                            <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                        </CardContent>
                                    </Card>
                                }
                            >
                                <GlobalPayments />
                            </Suspense>
                        )}

                        {activeSection === 'gateways' && (
                            <Suspense
                                fallback={
                                    <Card>
                                        <CardContent className="flex h-64 items-center justify-center">
                                            <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                        </CardContent>
                                    </Card>
                                }
                            >
                                <Gateways />
                            </Suspense>
                        )}

                        {activeSection === 'marketplace' && (
                            <ErrorBoundary>
                                <Suspense
                                    fallback={
                                        <Card>
                                            <CardContent className="flex h-64 items-center justify-center">
                                                <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                            </CardContent>
                                        </Card>
                                    }
                                >
                                    <Marketplace />
                                </Suspense>
                            </ErrorBoundary>
                        )}

                        {activeSection === 'wallets' && (
                            <ErrorBoundary>
                                <Suspense
                                    fallback={
                                        <Card>
                                            <CardContent className="flex h-64 items-center justify-center">
                                                <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                            </CardContent>
                                        </Card>
                                    }
                                >
                                    <WalletSettings />
                                </Suspense>
                            </ErrorBoundary>
                        )}

                        {activeSection === 'webhooks' && (
                            <Suspense
                                fallback={
                                    <Card>
                                        <CardContent className="flex h-64 items-center justify-center">
                                            <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                        </CardContent>
                                    </Card>
                                }
                            >
                                <WebhooksPage />
                            </Suspense>
                        )}

                        {activeSection === 'financial-automations' && (
                            <Suspense
                                fallback={
                                    <Card>
                                        <CardContent className="flex h-64 items-center justify-center">
                                            <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                        </CardContent>
                                    </Card>
                                }
                            >
                                <FinancialAutomations />
                            </Suspense>
                        )}

                        {activeSection === 'cta' && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Sección CTA Final</CardTitle>
                                    <CardDescription>
                                        El llamado a la acción antes del footer
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="space-y-2">
                                        <Label>Título</Label>
                                        <Input
                                            value={data.cta?.titulo}
                                            onChange={(e) =>
                                                setData('cta', {
                                                    ...data.cta!,
                                                    titulo: e.target.value,
                                                })
                                            }
                                            placeholder="¿Listo para transformar tu negocio?"
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Descripción</Label>
                                        <Input
                                            value={data.cta?.descripcion}
                                            onChange={(e) =>
                                                setData('cta', {
                                                    ...data.cta!,
                                                    descripcion: e.target.value,
                                                })
                                            }
                                            placeholder="Únete a miles de empresas..."
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Texto del Botón</Label>
                                        <Input
                                            value={data.cta?.boton}
                                            onChange={(e) =>
                                                setData('cta', {
                                                    ...data.cta!,
                                                    boton: e.target.value,
                                                })
                                            }
                                            placeholder="Crear cuenta gratis"
                                        />
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        {activeSection === 'pages' && (
                            <div className="grid gap-6">
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2">
                                            <span>📄</span> Páginas de
                                            Navegación
                                        </CardTitle>
                                        <CardDescription>
                                            Controla la visibilidad y edita el
                                            contenido de cada página
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-8">
                                        {/* Marca */}
                                        <div className="rounded-xl border bg-muted/30 p-4">
                                            <div className="flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Nombre / Logo de la
                                                        aplicación
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        Muestra u oculta el logo
                                                        y nombre en el header
                                                        del sitio público
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.app_brand_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            app_brand_visible:
                                                                v,
                                                        })
                                                    }
                                                />
                                            </div>
                                        </div>

                                        {/* Quiénes Somos */}
                                        <div className="rounded-xl border p-4">
                                            <div className="mb-4 flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Quiénes Somos
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        /{'quienes-somos'}
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.quienes_somos_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            quienes_somos_visible:
                                                                v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-4">
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Etiqueta del enlace
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.quienes_somos_label ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    quienes_somos_label:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Quiénes Somos"
                                                        />
                                                    </div>
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Subtítulo
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.quienes_somos_subtitle ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    quienes_somos_subtitle:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Conoce nuestra historia"
                                                        />
                                                    </div>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Imagen de portada
                                                    </Label>
                                                    <ImageUploadField
                                                        label="Imagen - Quiénes Somos"
                                                        currentUrl={
                                                            settings.nav_quienes_somos_image ||
                                                            null
                                                        }
                                                        urlValue={
                                                            data.nav
                                                                ?.quienes_somos_image ||
                                                            ''
                                                        }
                                                        onUrlChange={(v) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                quienes_somos_image:
                                                                    v,
                                                            })
                                                        }
                                                        onFileChange={(f) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                quienes_somos_image_file:
                                                                    f,
                                                            })
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Contenido de la página
                                                    </Label>
                                                    <RichEditor
                                                        value={
                                                            data.nav
                                                                ?.quienes_somos_content ||
                                                            ''
                                                        }
                                                        onChange={(html) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                quienes_somos_content:
                                                                    html,
                                                            })
                                                        }
                                                        placeholder="Escribe el contenido de la página Quiénes Somos..."
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        {/* Feedback */}
                                        <div className="rounded-xl border p-4">
                                            <div className="mb-4 flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Feedback
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        /{'feedback'}
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.feedback_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            feedback_visible: v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-4">
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Etiqueta del enlace
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.feedback_label ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    feedback_label:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Feedback"
                                                        />
                                                    </div>
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Subtítulo
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.feedback_subtitle ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    feedback_subtitle:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Tu opinión importa"
                                                        />
                                                    </div>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Imagen de portada
                                                    </Label>
                                                    <ImageUploadField
                                                        label="Imagen - Feedback"
                                                        currentUrl={
                                                            settings.nav_feedback_image ||
                                                            null
                                                        }
                                                        urlValue={
                                                            data.nav
                                                                ?.feedback_image ||
                                                            ''
                                                        }
                                                        onUrlChange={(v) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                feedback_image:
                                                                    v,
                                                            })
                                                        }
                                                        onFileChange={(f) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                feedback_image_file:
                                                                    f,
                                                            })
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Contenido de la página
                                                    </Label>
                                                    <RichEditor
                                                        value={
                                                            data.nav
                                                                ?.feedback_content ||
                                                            ''
                                                        }
                                                        onChange={(html) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                feedback_content:
                                                                    html,
                                                            })
                                                        }
                                                        placeholder="Escribe el contenido de la página Feedback..."
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        {/* Nuestra Fundación */}
                                        <div className="rounded-xl border p-4">
                                            <div className="mb-4 flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Nuestra Fundación
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        /{'fundacion'}
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.fundacion_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            fundacion_visible:
                                                                v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-4">
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Etiqueta del enlace
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.fundacion_label ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    fundacion_label:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Nuestra Fundación"
                                                        />
                                                    </div>
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Subtítulo
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.fundacion_subtitle ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    fundacion_subtitle:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Transformando vidas"
                                                        />
                                                    </div>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Imagen de portada
                                                    </Label>
                                                    <ImageUploadField
                                                        label="Imagen - Fundación"
                                                        currentUrl={
                                                            settings.nav_fundacion_image ||
                                                            null
                                                        }
                                                        urlValue={
                                                            data.nav
                                                                ?.fundacion_image ||
                                                            ''
                                                        }
                                                        onUrlChange={(v) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                fundacion_image:
                                                                    v,
                                                            })
                                                        }
                                                        onFileChange={(f) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                fundacion_image_file:
                                                                    f,
                                                            })
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Contenido de la página
                                                    </Label>
                                                    <RichEditor
                                                        value={
                                                            data.nav
                                                                ?.fundacion_content ||
                                                            ''
                                                        }
                                                        onChange={(html) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                fundacion_content:
                                                                    html,
                                                            })
                                                        }
                                                        placeholder="Escribe el contenido de la página Fundación..."
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                        {/* Términos y Condiciones */}
                                        <div className="rounded-xl border p-4">
                                            <div className="mb-4 flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Términos y Condiciones
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        /{'terminos'}
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.terminos_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            terminos_visible: v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-4">
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Etiqueta del enlace
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.terminos_label ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    terminos_label:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Términos y Condiciones"
                                                        />
                                                    </div>
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Subtítulo
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.terminos_subtitle ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    terminos_subtitle:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Conoce nuestros términos y condiciones..."
                                                        />
                                                    </div>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Contenido de la página
                                                    </Label>
                                                    <RichEditor
                                                        value={
                                                            data.nav
                                                                ?.terminos_content ||
                                                            ''
                                                        }
                                                        onChange={(html) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                terminos_content:
                                                                    html,
                                                            })
                                                        }
                                                        placeholder="Escribe el contenido de Términos y Condiciones..."
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        {/* Política de Privacidad */}
                                        <div className="rounded-xl border p-4">
                                            <div className="mb-4 flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Política de Privacidad
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        /{'privacidad'}
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.privacidad_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            privacidad_visible:
                                                                v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-4">
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Etiqueta del enlace
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.privacidad_label ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    privacidad_label:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Política de Privacidad"
                                                        />
                                                    </div>
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Subtítulo
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.privacidad_subtitle ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    privacidad_subtitle:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Tu privacidad es importante para nosotros..."
                                                        />
                                                    </div>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Contenido de la página
                                                    </Label>
                                                    <RichEditor
                                                        value={
                                                            data.nav
                                                                ?.privacidad_content ||
                                                            ''
                                                        }
                                                        onChange={(html) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                privacidad_content:
                                                                    html,
                                                            })
                                                        }
                                                        placeholder="Escribe el contenido de la Política de Privacidad..."
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        {/* Contacto */}
                                        <div className="rounded-xl border p-4">
                                            <div className="mb-4 flex items-center justify-between">
                                                <div>
                                                    <h4 className="font-semibold">
                                                        Contacto
                                                    </h4>
                                                    <p className="text-sm text-muted-foreground">
                                                        /{'contacto'}
                                                    </p>
                                                </div>
                                                <Switch
                                                    checked={
                                                        data.nav
                                                            ?.contacto_visible ??
                                                        true
                                                    }
                                                    onCheckedChange={(v) =>
                                                        setData('nav', {
                                                            ...data.nav!,
                                                            contacto_visible: v,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-4">
                                                <div className="grid gap-4 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Etiqueta del enlace
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.contacto_label ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    contacto_label:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Contacto"
                                                        />
                                                    </div>
                                                    <div className="space-y-1.5">
                                                        <Label className="text-xs">
                                                            Subtítulo
                                                        </Label>
                                                        <Input
                                                            value={
                                                                data.nav
                                                                    ?.contacto_subtitle ||
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setData('nav', {
                                                                    ...data.nav!,
                                                                    contacto_subtitle:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            placeholder="Escríbenos, estamos para ayudarte..."
                                                        />
                                                    </div>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label className="text-xs">
                                                        Contenido de la página
                                                    </Label>
                                                    <RichEditor
                                                        value={
                                                            data.nav
                                                                ?.contacto_content ||
                                                            ''
                                                        }
                                                        onChange={(html) =>
                                                            setData('nav', {
                                                                ...data.nav!,
                                                                contacto_content:
                                                                    html,
                                                            })
                                                        }
                                                        placeholder="Escribe el contenido de la página de Contacto..."
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                                {isMaster && (
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="flex items-center gap-2">
                                                <span>📱</span> Descarga de APKs
                                            </CardTitle>
                                            <CardDescription>
                                                Configura los APKs disponibles para descarga (clientes
                                                "east" y repartidores). Esta sección solo es visible
                                                para Masters.
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="space-y-6">
                                            <div className="space-y-2">
                                                <Label>
                                                    Habilitar página de descarga de APKs
                                                </Label>
                                                <Switch
                                                    checked={data.apk.download_visible}
                                                    onCheckedChange={toggleApkDownloadVisible}
                                                />
                                            </div>
                                            {apkGroups.map((group) => (
                                                    <Card
                                                        key={group}
                                                        className="border-l-4"
                                                    >
                                                        <CardHeader>
                                                            <CardTitle>
                                                                {group === 'east'
                                                                    ? 'App Clientes (East)'
                                                                    : 'App Repartidores'}
                                                            </CardTitle>
                                                            <CardDescription>
                                                                {group === 'east'
                                                                    ? 'APK para clientes'
                                                                    : 'APK para repartidores'}
                                                            </CardDescription>
                                                        </CardHeader>
                                                        <CardContent
                                                            className="space-y-4"
                                                        >
                                                            <div
                                                                className="grid gap-4 sm:grid-cols-2"
                                                            >
                                                                <div
                                                                    className="space-y-1"
                                                                >
                                                                    <Label
                                                                        className="text-xs"
                                                                    >
                                                                        Título del enlace
                                                                    </Label>
                                                                    <Input
                                                                        value={
                                                                            data.apk[group].title
                                                                        }
                                                                        onChange={(e) =>
                                                                            updateApkScalar(
                                                                                group,
                                                                                'title',
                                                                                e.target.value,
                                                                            )
                                                                        }
                                                                        placeholder={
                                                                            group === 'east'
                                                                                ? 'Descargar App RedCliente'
                                                                                : 'Descargar App Repartidores'
                                                                        }
                                                                    />
                                                                </div>
                                                                <div
                                                                    className="space-y-1"
                                                                >
                                                                    <Label
                                                                        className="text-xs"
                                                                    >
                                                                        Cantidad de fotos
                                                                    </Label>
                                                                    <select
                                                                        value={String(
                                                                            data.apk[group]
                                                                                .photos_count,
                                                                        )}
                                                                        onChange={(e) =>
                                                                            updateApkScalar(
                                                                                group,
                                                                                'photos_count',
                                                                                Number(e.target.value),
                                                                            )
                                                                        }
                                                                        className="input input-sm"
                                                                    >
                                                                        <option value="3">
                                                                            3 fotos
                                                                        </option>
                                                                        <option value="5">
                                                                            5 fotos
                                                                        </option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div className="space-y-1">
                                                                <Label
                                                                    className="text-xs"
                                                                >
                                                                    Subtítulo / descripción
                                                                </Label>
                                                                <Input
                                                                    value={
                                                                        data.apk[group].subtitle
                                                                    }
                                                                    onChange={(e) =>
                                                                        updateApkScalar(
                                                                            group,
                                                                            'subtitle',
                                                                            e.target.value,
                                                                        )
                                                                    }
                                                                    placeholder={
                                                                        group === 'east'
                                                                            ? 'Lleva tu negocio en el bolsillo...'
                                                                            : 'Gestiona tus repartos...'
                                                                    }
                                                                />
                                                            </div>
                                                            <div className="space-y-1">
                                                                <Label
                                                                    className="text-xs"
                                                                >
                                                                    Archivo APK (.apk)
                                                                </Label>
                                                                <input
                                                                    type="file"
                                                                    accept=".apk"
                                                                    onChange={(e) =>
                                                                        updateApkFileUpload(
                                                                            group,
                                                                            e.target
                                                                                .files?.[0] ??
                                                                            null,
                                                                        )
                                                                    }
                                                                    className="file-input file-input-bordered w-full"
                                                                />
                                                                {data.apk[group].file && (
                                                                    <a
                                                                        href={
                                                                            data.apk[group].file
                                                                        }
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        className="text-sm text-primary hover:underline"
                                                                    >
                                                                        Ver APK actual
                                                                    </a>
                                                                )}
                                                            </div>
                                                            <div className="space-y-2">
                                                                <Label
                                                                    className="text-xs"
                                                                >
                                                                    Fotos de la app
                                                                </Label>
                                                                <div className="space-y-3">
                                                                     {[1, 2, 3, 4, 5]
                                                                         .slice(0, data.apk[group].photos_count)
                                                                         .map((i) => {
                                                                        const photo =
                                                                            (data.apk[group] as unknown as Record<string, { url: string; file: File | null }>)[
                                                                                `photo_${i}`
                                                                            ];
                                                                        const previewSrc = photo.file
                                                                            ? URL.createObjectURL(
                                                                                    photo.file,
                                                                                )
                                                                            : photo.url || undefined;
                                                                        return (
                                                                            <div
                                                                                key={i}
                                                                                className="rounded-xl border p-3 flex items-center gap-3"
                                                                            >
                                                                                <div
                                                                                    className="flex shrink-0 items-center gap-2"
                                                                                >
                                                                                    <span
                                                                                        className="text-xs font-medium text-muted-foreground"
                                                                                    >
                                                                                        Foto {i}
                                                                                    </span>
                                                                                </div>
                                                                                <div
                                                                                    className="flex-1 grid gap-2 sm:grid-cols-2"
                                                                                >
                                                                                    <div
                                                                                        className="space-y-1"
                                                                                    >
                                                                                        <Label
                                                                                            className="text-xs leading-none"
                                                                                        >
                                                                                            URL
                                                                                        </Label>
                                                                                        <Input
                                                                                            value={
                                                                                                photo.url
                                                                                            }
                                                                                            onChange={(e) =>
                                                                                                updateApkPhotoUrl(
                                                                                                    group,
                                                                                                    i,
                                                                                                    e.target.value,
                                                                                                )
                                                                                            }
                                                                                            placeholder="https://ejemplo.com/foto.png"
                                                                                        />
                                                                                    </div>
                                                                                    <div
                                                                                        className="space-y-1"
                                                                                    >
                                                                                        <Label
                                                                                            className="text-xs leading-none"
                                                                                        >
                                                                                            Subir
                                                                                        </Label>
                                                                                        <input
                                                                                            type="file"
                                                                                            accept="image/*"
                                                                                            onChange={(e) =>
                                                                                                updateApkPhotoFile(
                                                                                                    group,
                                                                                                    i,
                                                                                                    e.target.files?.[0] ??
                                                                                                        null,
                                                                                                )
                                                                                            }
                                                                                            className="file-input file-input-bordered w-full"
                                                                                        />
                                                                                    </div>
                                                                                </div>
                                                                                {previewSrc && (
                                                                                    <img
                                                                                        src={previewSrc}
                                                                                        alt=""
                                                                                        className="h-16 w-20 rounded object-cover border"
                                                                                        onError={(e) => {
                                                                                            (e.target as HTMLImageElement).style.display =
                                                                                                'none';
                                                                                        }}
                                                                                    />
                                                                                )}
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => {
                                                                                        updateApkPhotoUrl(
                                                                                            group,
                                                                                            i,
                                                                                            '',
                                                                                        );
                                                                                        updateApkPhotoFile(
                                                                                            group,
                                                                                            i,
                                                                                            null,
                                                                                        );
                                                                                    }}
                                                                                    className="text-xs text-destructive hover:text-destructive/80"
                                                                                >
                                                                                    Quitar
                                                                                </button>
                                                                            </div>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </div>
                                                        </CardContent>
                                                    </Card>
                                                ),
                                            )}
                                        </CardContent>
                                    </Card>
                                )}
                            </div>
                        )}

                        {activeSection === 'email-marketing' && (
                            <Suspense
                                fallback={
                                    <Card>
                                        <CardContent className="flex h-64 items-center justify-center">
                                            <div className="h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
                                        </CardContent>
                                    </Card>
                                }
                            >
                                <EmailMarketingPage templates={templates} />
                            </Suspense>
                        )}

                        {activeSection === 'social' && (
                            <div>
                                <div className="grid gap-6 md:grid-cols-2">
                                    {isMaster && (
                                        <Card className="md:col-span-2">
                                            <CardHeader>
                                                <CardTitle>
                                                    WhatsApp de contacto
                                                </CardTitle>
                                                <CardDescription>
                                                    Se usa en el contacto de la
                                                    página de inicio y para
                                                    compartir el resumen de
                                                    ventas del POS.
                                                </CardDescription>
                                            </CardHeader>
                                            <CardContent className="space-y-2">
                                                <Label htmlFor="whatsapp-contact-url">
                                                    Enlace de WhatsApp
                                                </Label>
                                                <Input
                                                    id="whatsapp-contact-url"
                                                    type="url"
                                                    placeholder="https://wa.me/56912345678"
                                                    value={
                                                        whatsappForm.data
                                                            .whatsapp_contact_url
                                                    }
                                                    aria-invalid={
                                                        !!whatsappForm.errors
                                                            .whatsapp_contact_url
                                                    }
                                                    onChange={(event) =>
                                                        whatsappForm.setData(
                                                            'whatsapp_contact_url',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                {whatsappForm.errors
                                                    .whatsapp_contact_url && (
                                                    <p
                                                        className="text-sm text-destructive"
                                                        role="alert"
                                                    >
                                                        {
                                                            whatsappForm.errors
                                                                .whatsapp_contact_url
                                                        }
                                                    </p>
                                                )}
                                                <div className="flex flex-wrap gap-2 pt-2">
                                                    {whatsappContactIsValid ? (
                                                        <Button
                                                            asChild
                                                            variant="outline"
                                                        >
                                                            <a
                                                                href={`${whatsappContact}?text=${encodeURIComponent('Mensaje de prueba de RedCliente.')}`}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                            >
                                                                Probar WhatsApp
                                                            </a>
                                                        </Button>
                                                    ) : (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            disabled
                                                        >
                                                            Probar WhatsApp
                                                        </Button>
                                                    )}
                                                    <Button
                                                        type="button"
                                                        disabled={
                                                            whatsappForm.processing
                                                        }
                                                        onClick={() =>
                                                            whatsappForm.patch(
                                                                updateWhatsAppContact.url(),
                                                                {
                                                                    preserveScroll: true,
                                                                    onSuccess:
                                                                        () =>
                                                                            toast.success(
                                                                                'WhatsApp de contacto guardado.',
                                                                            ),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Guardar WhatsApp
                                                    </Button>
                                                </div>
                                            </CardContent>
                                        </Card>
                                    )}
                                    <Card>
                                        <CardHeader>
                                            <CardTitle>
                                                Google y Facebook
                                            </CardTitle>
                                            <CardDescription>
                                                Los accesos de Google y Facebook
                                                se administran en Login y APK
                                                con el rol Master.
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="flex items-center gap-2">
                                                <span>✈️ Telegram Login</span>
                                            </CardTitle>
                                            <CardDescription>
                                                Credenciales del bot para el
                                                inicio de sesión con Telegram.
                                                Crea el bot en @BotFather y
                                                ejecuta{' '}
                                                <code className="rounded bg-muted px-1">
                                                    /setdomain
                                                </code>{' '}
                                                con el dominio de la app
                                                (requiere HTTPS).
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="telegram_login_bot_name">
                                                    Bot Username
                                                </Label>
                                                <Input
                                                    id="telegram_login_bot_name"
                                                    value={
                                                        data.telegram_login_bot_name
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'telegram_login_bot_name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="mi_plataforma_bot"
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="telegram_login_bot_token">
                                                    Bot Token
                                                </Label>
                                                <Input
                                                    id="telegram_login_bot_token"
                                                    type="password"
                                                    value={
                                                        data.telegram_login_bot_token
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'telegram_login_bot_token',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="123456789:AA..."
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="telegram_login_redirect_uri">
                                                    Redirect URI
                                                </Label>
                                                <Input
                                                    id="telegram_login_redirect_uri"
                                                    value={
                                                        data.telegram_login_redirect_uri
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'telegram_login_redirect_uri',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="https://tu-dominio.cl/auth/telegram/callback"
                                                />
                                            </div>
                                            <div className="flex flex-col gap-2">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={
                                                        testTelegramLoginConnection
                                                    }
                                                    disabled={
                                                        testingTelegramLogin
                                                    }
                                                    className="w-full gap-2"
                                                >
                                                    {testingTelegramLogin ? (
                                                        <div className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                                    ) : (
                                                        <RefreshCw className="h-4 w-4" />
                                                    )}
                                                    {testingTelegramLogin
                                                        ? 'Probando conexión...'
                                                        : 'Probar Conexión'}
                                                </Button>
                                                <Button
                                                    type="submit"
                                                    form="config-form"
                                                    disabled={processing}
                                                    className="w-full gap-2"
                                                >
                                                    {processing ? (
                                                        <div className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                                    ) : (
                                                        <Check className="h-4 w-4" />
                                                    )}
                                                    {processing
                                                        ? 'Guardando...'
                                                        : 'Guardar Cambios'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="destructive"
                                                    onClick={
                                                        disconnectTelegramLogin
                                                    }
                                                    disabled={
                                                        disconnectingTelegramLogin
                                                    }
                                                    className="w-full gap-2"
                                                >
                                                    {disconnectingTelegramLogin ? (
                                                        <div className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                                    ) : (
                                                        <Trash2 className="h-4 w-4" />
                                                    )}
                                                    {disconnectingTelegramLogin
                                                        ? 'Desvinculando...'
                                                        : 'Desvincular Bot'}
                                                </Button>
                                            </div>
                                        </CardContent>
                                    </Card>
                                </div>
                            </div>
                        )}

                        {activeSection === 'n8n' && isN8nAllowed && (
                            <div className="grid gap-6 md:grid-cols-2">
                                <Card className="md:col-span-2">
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2">
                                            <span>⚡ n8n</span>
                                        </CardTitle>
                                        <CardDescription>
                                            Configuración global de n8n para
                                            automatización de reportes. Esta
                                            integración es utilizada por todos
                                            los negocios del sistema.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="n8n_base_url">
                                                Base URL *
                                            </Label>
                                            <Input
                                                id="n8n_base_url"
                                                value={n8nConfig.base_url}
                                                onChange={(e) =>
                                                    setN8nConfig((prev) => ({
                                                        ...prev,
                                                        base_url:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="https://n8n.tudominio.com"
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="n8n_webhook_url">
                                                Webhook URL
                                            </Label>
                                            <Input
                                                id="n8n_webhook_url"
                                                value={n8nConfig.webhook_url}
                                                onChange={(e) =>
                                                    setN8nConfig((prev) => ({
                                                        ...prev,
                                                        webhook_url:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="https://n8n.tudominio.com/webhook/reporte-diario"
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="n8n_telegram_proxy_url">
                                                Telegram Proxy URL
                                            </Label>
                                            <Input
                                                id="n8n_telegram_proxy_url"
                                                value={
                                                    n8nConfig.telegram_proxy_url
                                                }
                                                onChange={(e) =>
                                                    setN8nConfig((prev) => ({
                                                        ...prev,
                                                        telegram_proxy_url:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="https://n8n.redcliente.cl/webhook/telegram-proxy"
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                URL del webhook de n8n para el
                                                proxy de Telegram. Se usa para
                                                notificar la configuración de
                                                canales.
                                            </p>
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="n8n_api_key">
                                                API Key
                                            </Label>
                                            <Input
                                                id="n8n_api_key"
                                                type="password"
                                                value={n8nConfig.api_key}
                                                onChange={(e) =>
                                                    setN8nConfig((prev) => ({
                                                        ...prev,
                                                        api_key: e.target.value,
                                                    }))
                                                }
                                                placeholder={
                                                    n8nLoaded &&
                                                    !n8nConfig.api_key
                                                        ? '•••••••••••••••• (ya configurada)'
                                                        : 'Ingresa la API Key'
                                                }
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                La API Key se almacena
                                                encriptada. Si se deja vacía, se
                                                mantendrá la existente.
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Switch
                                                id="n8n_is_active"
                                                checked={n8nConfig.is_active}
                                                onCheckedChange={(checked) =>
                                                    setN8nConfig((prev) => ({
                                                        ...prev,
                                                        is_active: checked,
                                                    }))
                                                }
                                            />
                                            <Label htmlFor="n8n_is_active">
                                                Activo
                                            </Label>
                                        </div>
                                        <div className="flex gap-3">
                                            <Button
                                                type="button"
                                                onClick={async () => {
                                                    setSavingN8n(true);
                                                    try {
                                                        await axios.put(
                                                            '/api/system-integrations/n8n',
                                                            {
                                                                base_url:
                                                                    n8nConfig.base_url ||
                                                                    null,
                                                                webhook_url:
                                                                    n8nConfig.webhook_url ||
                                                                    null,
                                                                telegram_proxy_url:
                                                                    n8nConfig.telegram_proxy_url ||
                                                                    null,
                                                                api_key:
                                                                    n8nConfig.api_key ||
                                                                    undefined,
                                                                is_active:
                                                                    n8nConfig.is_active,
                                                            },
                                                        );
                                                        toast.success(
                                                            'Configuración guardada correctamente',
                                                        );
                                                    } catch {
                                                        toast.error(
                                                            'Error al guardar la configuración',
                                                        );
                                                    } finally {
                                                        setSavingN8n(false);
                                                    }
                                                }}
                                                disabled={savingN8n}
                                                className="gap-2"
                                            >
                                                {savingN8n ? (
                                                    <div className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                                ) : null}
                                                {savingN8n
                                                    ? 'Guardando...'
                                                    : 'Guardar Configuración'}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={async () => {
                                                    setTestingN8n(true);
                                                    try {
                                                        const res =
                                                            await axios.post(
                                                                '/api/system-integrations/n8n/test',
                                                            );
                                                        if (res.data.success) {
                                                            toast.success(
                                                                res.data
                                                                    .message ||
                                                                    'Conexión exitosa',
                                                            );
                                                        } else {
                                                            toast.error(
                                                                res.data
                                                                    .message ||
                                                                    'No se pudo conectar',
                                                            );
                                                        }
                                                    } catch (error: any) {
                                                        toast.error(
                                                            error.response?.data
                                                                ?.message ||
                                                                'Error al probar la conexión',
                                                        );
                                                    } finally {
                                                        setTestingN8n(false);
                                                    }
                                                }}
                                                disabled={testingN8n}
                                                className="gap-2"
                                            >
                                                {testingN8n ? (
                                                    <div className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                                ) : (
                                                    <RefreshCw className="h-4 w-4" />
                                                )}
                                                {testingN8n
                                                    ? 'Probando conexión...'
                                                    : 'Probar Conexión n8n'}
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            </div>
                        )}

                        {activeSection === 'logs' && (
                            <div className="grid gap-6 lg:grid-cols-4">
                                <div className="lg:col-span-3">
                                    <Card className="overflow-hidden border-border/50 shadow-sm">
                                        <CardHeader className="border-b border-border/50 bg-gradient-to-r from-muted/50 to-muted/20 pb-4">
                                            <div className="flex items-center justify-between">
                                                <div className="flex items-center gap-3">
                                                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                                        <span className="text-lg">
                                                            📋
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <CardTitle className="text-lg">
                                                            Registro de Logs
                                                        </CardTitle>
                                                        <CardDescription>
                                                            Últimos 100 eventos
                                                            del sistema
                                                        </CardDescription>
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <div className="flex items-center gap-1 rounded-lg border p-0.5">
                                                        <Button
                                                            variant={
                                                                viewMode ===
                                                                'table'
                                                                    ? 'secondary'
                                                                    : 'ghost'
                                                            }
                                                            size="sm"
                                                            onClick={() =>
                                                                setViewMode(
                                                                    'table',
                                                                )
                                                            }
                                                            className="h-8 w-8 p-0"
                                                        >
                                                            <List className="h-4 w-4" />
                                                        </Button>
                                                        <Button
                                                            variant={
                                                                viewMode ===
                                                                'cards'
                                                                    ? 'secondary'
                                                                    : 'ghost'
                                                            }
                                                            size="sm"
                                                            onClick={() =>
                                                                setViewMode(
                                                                    'cards',
                                                                )
                                                            }
                                                            className="h-8 w-8 p-0"
                                                        >
                                                            <LayoutGrid className="h-4 w-4" />
                                                        </Button>
                                                    </div>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        className="gap-2"
                                                        onClick={() =>
                                                            window.location.reload()
                                                        }
                                                    >
                                                        <RefreshCw className="h-4 w-4" />
                                                        Actualizar
                                                    </Button>
                                                </div>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="p-0">
                                            {!logs || logs.length === 0 ? (
                                                <div className="flex flex-col items-center justify-center p-12 text-center">
                                                    <div className="mb-4 rounded-full bg-green-100 p-4 dark:bg-green-900/30">
                                                        <Check className="h-8 w-8 text-green-600 dark:text-green-400" />
                                                    </div>
                                                    <p className="mb-1 text-lg font-medium">
                                                        Sin registros
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        No hay eventos en el log
                                                        del sistema
                                                    </p>
                                                </div>
                                            ) : viewMode === 'table' ? (
                                                <div className="max-h-[600px] overflow-auto">
                                                    <table className="w-full text-sm">
                                                        <thead className="bg-muted/50 text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                                            <tr>
                                                                <th className="px-4 py-3 text-left">
                                                                    Nivel
                                                                </th>
                                                                <th className="px-4 py-3 text-left">
                                                                    Entorno
                                                                </th>
                                                                <th className="px-4 py-3 text-left">
                                                                    Fecha
                                                                </th>
                                                                <th className="px-4 py-3 text-left">
                                                                    Mensaje
                                                                </th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-border/30">
                                                            {logs.map(
                                                                (
                                                                    log: any,
                                                                    index: number,
                                                                ) => (
                                                                    <tr
                                                                        key={
                                                                            index
                                                                        }
                                                                        className="group transition-colors hover:bg-muted/30"
                                                                    >
                                                                        <td className="px-4 py-3">
                                                                            <span
                                                                                className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-bold tracking-wider uppercase shadow-sm ${log.level === 'ERROR' || log.level === 'EMERGENCY' || log.level === 'CRITICAL' || log.level === 'ALERT' ? 'border border-red-200 bg-red-100 text-red-700' : log.level === 'WARNING' || log.level === 'NOTICE' ? 'border border-amber-200 bg-amber-100 text-amber-700' : log.level === 'DEBUG' ? 'border border-gray-200 bg-gray-100 text-gray-700' : 'border border-emerald-200 bg-emerald-100 text-emerald-700'}`}
                                                                            >
                                                                                <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-current" />
                                                                                {
                                                                                    log.level
                                                                                }
                                                                            </span>
                                                                        </td>
                                                                        <td className="px-4 py-3">
                                                                            <span className="rounded-md border border-border bg-muted/50 px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                                                {
                                                                                    log.environment
                                                                                }
                                                                            </span>
                                                                        </td>
                                                                        <td className="px-4 py-3 font-mono text-[11px] text-muted-foreground">
                                                                            {
                                                                                log.date
                                                                            }
                                                                        </td>
                                                                        <td className="px-4 py-3">
                                                                            <p className="line-clamp-2 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap text-foreground/80">
                                                                                {
                                                                                    log.message
                                                                                }
                                                                            </p>
                                                                        </td>
                                                                    </tr>
                                                                ),
                                                            )}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            ) : (
                                                <div className="max-h-[600px] overflow-y-auto">
                                                    <div className="divide-y divide-border/30">
                                                        {logs.map(
                                                            (
                                                                log: any,
                                                                index: number,
                                                            ) => (
                                                                <div
                                                                    key={index}
                                                                    className="group p-4 transition-all hover:bg-muted/30"
                                                                >
                                                                    <div className="flex items-start justify-between gap-4">
                                                                        <div className="flex flex-wrap items-center gap-2">
                                                                            <span
                                                                                className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-bold tracking-wider uppercase shadow-sm ${
                                                                                    log.level ===
                                                                                        'ERROR' ||
                                                                                    log.level ===
                                                                                        'EMERGENCY' ||
                                                                                    log.level ===
                                                                                        'CRITICAL' ||
                                                                                    log.level ===
                                                                                        'ALERT'
                                                                                        ? 'border border-red-200 bg-red-100 text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-400'
                                                                                        : log.level ===
                                                                                                'WARNING' ||
                                                                                            log.level ===
                                                                                                'NOTICE'
                                                                                          ? 'border border-amber-200 bg-amber-100 text-amber-700 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-400'
                                                                                          : log.level ===
                                                                                              'DEBUG'
                                                                                            ? 'border border-gray-200 bg-gray-100 text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400'
                                                                                            : 'border border-emerald-200 bg-emerald-100 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400'
                                                                                }`}
                                                                            >
                                                                                <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-current" />
                                                                                {
                                                                                    log.level
                                                                                }
                                                                            </span>
                                                                            <span className="rounded-md border border-border bg-muted/50 px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                                                {
                                                                                    log.environment
                                                                                }
                                                                            </span>
                                                                        </div>
                                                                        <div className="flex items-center gap-2 font-mono text-[11px] text-muted-foreground/70">
                                                                            <span className="hidden sm:inline">
                                                                                <span className="mr-1">
                                                                                    🕒
                                                                                </span>
                                                                                {
                                                                                    log.date
                                                                                }
                                                                            </span>
                                                                        </div>
                                                                    </div>
                                                                    <div className="mt-3 rounded-lg border-l-2 border-muted-foreground/20 bg-muted/30 p-3">
                                                                        <p className="font-mono text-xs leading-relaxed break-words whitespace-pre-wrap text-foreground/80">
                                                                            {
                                                                                log.message
                                                                            }
                                                                        </p>
                                                                    </div>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                </div>
                                <div className="lg:col-span-1">
                                    <Card className="sticky top-6 overflow-hidden border-border/50 shadow-sm">
                                        <CardHeader className="border-b border-border/50 bg-gradient-to-r from-muted/50 to-muted/20 pb-4">
                                            <div className="flex items-center gap-3">
                                                <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-green-500/10 text-green-600">
                                                    <span className="text-lg">
                                                        👥
                                                    </span>
                                                </div>
                                                <div>
                                                    <CardTitle className="text-base">
                                                        En Línea
                                                    </CardTitle>
                                                    <CardDescription>
                                                        {onlineUsers.length}{' '}
                                                        usuario
                                                        {onlineUsers.length !==
                                                        1
                                                            ? 's'
                                                            : ''}{' '}
                                                        activo
                                                        {onlineUsers.length !==
                                                        1
                                                            ? 's'
                                                            : ''}
                                                    </CardDescription>
                                                </div>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="p-3">
                                            {!onlineUsers ||
                                            onlineUsers.length === 0 ? (
                                                <div className="flex flex-col items-center justify-center py-8 text-center">
                                                    <div className="mb-3 rounded-full bg-muted p-3">
                                                        <Users className="h-5 w-5 text-muted-foreground" />
                                                    </div>
                                                    <p className="text-sm text-muted-foreground">
                                                        Sin usuarios en línea
                                                    </p>
                                                </div>
                                            ) : (
                                                <div className="space-y-2">
                                                    {onlineUsers.map(
                                                        (user: any) => (
                                                            <div
                                                                key={user.id}
                                                                className="flex items-center gap-3 rounded-lg border bg-card p-2.5 transition-all hover:border-primary/20 hover:shadow-sm"
                                                            >
                                                                <div className="relative">
                                                                    <div className="flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-primary/20 to-primary/10 text-sm font-bold text-primary">
                                                                        {user.name
                                                                            .charAt(
                                                                                0,
                                                                            )
                                                                            .toUpperCase()}
                                                                    </div>
                                                                    <span className="absolute -right-0.5 -bottom-0.5 h-3 w-3 animate-pulse rounded-full border-2 border-card bg-green-500" />
                                                                </div>
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="truncate text-sm font-medium">
                                                                        {
                                                                            user.name
                                                                        }
                                                                    </p>
                                                                    <p className="truncate text-[10px] text-muted-foreground">
                                                                        {
                                                                            user.email
                                                                        }
                                                                    </p>
                                                                </div>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                </div>
                            </div>
                        )}
                    </form>

                    {activeSection === 'countries' && (
                        <CountriesTab countries={countries || []} />
                    )}

                    {activeSection === 'solicitudes-repartidores' && (
                        <RepartidorSolicitudes />
                    )}
                </div>
            </AppLayout>
        </>
    );
}
