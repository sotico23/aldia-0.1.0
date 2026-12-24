import { Link, usePage } from '@inertiajs/react';
import {
    Settings,
    User,
    Bell,
    Users,
    Store,
    Package,
    ShoppingCart,
    ShieldCheck,
    FileText,
    Building2,
    ClipboardList,
    CreditCard,
    GraduationCap,
    Truck,
    UsersRound,
    Wrench,
    Banknote,
    Clock,
    CalendarCheck,
    Briefcase,
    Tags,
    Activity,
    Gift,
    Target,
    Megaphone,
    Headset,
    Ticket,
} from 'lucide-react';
import { useState, useMemo } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Switch } from '@/components/ui/switch';
import {
    adminNavItems,
    canAny,
    filterNavItems,
    mainNavItems,
} from '@/config/navigation';
import type { NavItem } from '@/config/navigation';

interface Shortcut {
    id: string;
    title: string;
    href: string;
    icon: any;
    color: string;
    bg: string;
    hoverBorder: string;
    group: string;
    role?: string;
    permission?: string | string[];
}

const LEGACY_SHORTCUT_PATHS: Record<string, string> = {
    categorias: '/categorias',
    productos: '/productos',
    clientes: '/clientes',
    ventas: '/ventas',
    cotizaciones: '/cotizaciones',
    inventarios: '/inventarios',
    almacenes: '/almacenes',
    prospectos: '/prospectos',
    oportunidades: '/oportunidades',
    campanas: '/campanas',
    'call-center': '/call-center',
    tickets: '/tickets',
    compras: '/compras',
    produccion: '/ordenes-produccion',
    facturacion: '/facturacion',
    cobranzas: '/cobranzas',
    empleados: '/empleados',
    asistencia: '/asistencia',
    proyectos: '/proyectos',
    entregas: '/entregas',
    pos: '/pos',
    citas: '/appointments',
    cursos: '/cursos',
    perfil: '/profile',
    notificaciones_config: '/settings/notifications',
    sii: '/sii',
    marketplace: '/tienda',
    mis_pedidos: '/mis-pedidos',
    mis_ventas: '/pedidos-recibidos',
    recomienda: '/afiliados/recomendar',
    automatiza: '/canales',
};

const ICON_BY_PATH: Record<string, any> = {
    '/dashboard': Building2,
    '/categorias': Tags,
    '/productos': Package,
    '/clientes': Users,
    '/almacenes': Building2,
    '/prospectos': Target,
    '/oportunidades': Briefcase,
    '/cotizaciones': FileText,
    '/ventas': Banknote,
    '/campanas': Megaphone,
    '/call-center': Headset,
    '/tickets': Ticket,
    '/inventarios': Building2,
    '/movimientos': Activity,
    '/lotes': Package,
    '/proveedors': Truck,
    '/compras': ShoppingCart,
    '/vacios': Package,
    '/boms': Wrench,
    '/ordenes-produccion': Wrench,
    '/calidad': ShieldCheck,
    '/planificacion': CalendarCheck,
    '/facturacion': FileText,
    '/cobranzas': CreditCard,
    '/pagos': CreditCard,
    '/contabilidad': FileText,
    '/impuestos': FileText,
    '/billeteras': CreditCard,
    '/empleados': UsersRound,
    '/nominas': Banknote,
    '/asistencia': Clock,
    '/prestamos': CreditCard,
    '/prestamos/cuotas-pendientes': Clock,
    '/reclutamiento': UsersRound,
    '/evaluaciones': ClipboardList,
    '/proyectos': ClipboardList,
    '/hitos': ClipboardList,
    '/timesheets': Clock,
    '/gastos-proyecto': CreditCard,
    '/vehiculos': Truck,
    '/conductores': UsersRound,
    '/entregas': Truck,
    '/pos': Store,
    '/appointments': CalendarCheck,
    '/services': Briefcase,
    '/cursos': GraduationCap,
    '/raffles': Gift,
    '/profile': User,
    '/mi-informacion': User,
    '/settings/notifications': Bell,
};

const STATIC_SHORTCUTS: Shortcut[] = [
    {
        id: 'footer:mi-informacion',
        title: 'Mi Información',
        href: '/mi-informacion',
        icon: User,
        color: 'text-slate-700',
        bg: 'bg-slate-100',
        hoverBorder: 'hover:border-slate-300',
        group: 'Pie del sidebar',
    },
    {
        id: 'footer:configuracion-web',
        title: 'Configuración Web',
        href: '/configuracion-web',
        icon: Settings,
        color: 'text-slate-700',
        bg: 'bg-slate-100',
        hoverBorder: 'hover:border-slate-300',
        group: 'Pie del sidebar',
        permission: [
            'admin.web-settings.viewAny',
            'admin.configuracion.viewAny',
        ],
    },
    {
        id: 'footer:login-apk',
        title: 'Login y APK',
        href: '/configuracion-web/login-y-apk',
        icon: Settings,
        color: 'text-slate-700',
        bg: 'bg-slate-100',
        hoverBorder: 'hover:border-slate-300',
        group: 'Pie del sidebar',
        role: 'Master',
    },
];

function getSidebarShortcuts(
    roles: string[] = [],
    permissions: string[] = [],
): Shortcut[] {
    const sidebarItems = [...mainNavItems, ...adminNavItems()].map((item) =>
        item.title === 'Pagos en Línea' && roles.includes('Master')
            ? {
                  ...item,
                  items: [
                      ...(item.items ?? []),
                      {
                          title: 'Pasarelas de la plataforma',
                          href: '/pasarelas-plataforma',
                      },
                  ],
              }
            : item,
    );
    const permittedItems = filterNavItems(sidebarItems, permissions);
    const shortcuts: Shortcut[] = [];

    const visit = (items: NavItem[], section: string, parent?: string) => {
        for (const item of items) {
            const href =
                typeof item.href === 'string' ? item.href : item.href.url;
            if (item.items?.length) {
                visit(
                    item.items,
                    section,
                    parent ? `${parent} / ${item.title}` : item.title,
                );
            } else if (href.startsWith('/') && !href.startsWith('//')) {
                shortcuts.push({
                    id: `route:${href}`,
                    title: item.title,
                    href,
                    icon: ICON_BY_PATH[href] ?? Briefcase,
                    color: 'text-emerald-700',
                    bg: 'bg-emerald-50',
                    hoverBorder: 'hover:border-emerald-200',
                    group: parent ? `${section} / ${parent}` : section,
                });
            }
        }
    };

    for (const item of permittedItems) {
        const href = typeof item.href === 'string' ? item.href : item.href.url;
        if (item.items?.length) {
            visit(item.items, item.title);
        } else if (href.startsWith('/') && !href.startsWith('//')) {
            shortcuts.push({
                id: `route:${href}`,
                title: item.title,
                href,
                icon: ICON_BY_PATH[href] ?? Briefcase,
                color: 'text-emerald-700',
                bg: 'bg-emerald-50',
                hoverBorder: 'hover:border-emerald-200',
                group: item.group ?? 'General',
            });
        }
    }

    return [
        ...shortcuts,
        ...STATIC_SHORTCUTS.filter((shortcut) => {
            if (shortcut.role && !roles.includes(shortcut.role)) return false;
            if (
                shortcut.permission &&
                !permissions.includes('*') &&
                !canAny(shortcut.permission, permissions)
            ) {
                return false;
            }
            return true;
        }),
    ];
}

// Reemplazar iconos que falten o fallen
const FallbackIcon = ({ className }: { className?: string }) => (
    <Briefcase className={className} />
);

export default function QuickAccessWidget() {
    const { auth } = usePage().props as any;
    const userPermissions = useMemo(
        () => auth.user.permissions || [],
        [auth.user.permissions],
    );
    const availableShortcuts = useMemo(() => {
        return getSidebarShortcuts(auth.user.roles || [], userPermissions);
    }, [auth.user.roles, userPermissions]);

    const defaultSelection = [
        'route:/ventas',
        'route:/asistencia',
        'route:/productos',
        'route:/appointments',
    ];

    const [selectedIds, setSelectedIds] = useState<string[]>(() => {
        const saved = localStorage.getItem(`quick_access_${auth.user.id}`);
        if (saved) {
            try {
                const savedIds = JSON.parse(saved) as string[];
                return savedIds.map((id) =>
                    id.startsWith('route:') ||
                    id.startsWith('footer:') ||
                    id.startsWith('master:')
                        ? id
                        : LEGACY_SHORTCUT_PATHS[id]
                          ? `route:${LEGACY_SHORTCUT_PATHS[id]}`
                          : id,
                );
            } catch {
                return defaultSelection;
            }
        }
        return defaultSelection;
    });
    const toggleShortcut = (id: string) => {
        const newSelection = selectedIds.includes(id)
            ? selectedIds.filter((x) => x !== id)
            : [...selectedIds, id];

        setSelectedIds(newSelection);
        localStorage.setItem(
            `quick_access_${auth.user.id}`,
            JSON.stringify(newSelection),
        );
    };

    const visibleShortcuts = availableShortcuts.filter((s) =>
        selectedIds.includes(s.id),
    );

    // Agrupar los disponibles para el selector
    const groupedAvailable = availableShortcuts.reduce(
        (acc, curr) => {
            if (!acc[curr.group]) acc[curr.group] = [];
            acc[curr.group].push(curr);
            return acc;
        },
        {} as Record<string, Shortcut[]>,
    );

    return (
        <div className="relative flex h-full flex-col">
            <div className="absolute -top-12 right-2 z-10">
                <Dialog>
                    <DialogTrigger asChild>
                        <button className="group rounded-full border border-slate-100 bg-white p-2 text-slate-500 shadow-sm transition-all hover:text-slate-800 hover:shadow">
                            <Settings className="h-4 w-4 transition-transform duration-500 group-hover:rotate-90" />
                        </button>
                    </DialogTrigger>
                    <DialogContent className="flex max-h-[90dvh] w-[95vw] max-w-2xl flex-col overflow-hidden p-4 sm:p-6">
                        <DialogHeader className="shrink-0">
                            <DialogTitle className="text-lg font-black text-slate-800 sm:text-xl">
                                Personalizar Accesos Rápidos
                            </DialogTitle>
                            <p className="text-xs text-slate-500 sm:text-sm">
                                Selecciona los módulos que deseas ver en tu
                                panel de inicio rápido.
                            </p>
                        </DialogHeader>
                        <ScrollArea className="-mx-2 min-h-0 flex-1 overflow-y-auto px-2 sm:-mx-4 sm:px-4">
                            {Object.entries(groupedAvailable).map(
                                ([group, items]) => (
                                    <div key={group} className="mb-4 sm:mb-6">
                                        <h3 className="mb-2 border-b border-slate-100 pb-1 text-[10px] font-bold tracking-widest text-slate-400 uppercase sm:mb-3 sm:text-xs">
                                            {group}
                                        </h3>
                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 sm:gap-3">
                                            {items.map((item) => {
                                                const Icon =
                                                    item.icon || FallbackIcon;
                                                return (
                                                    <label
                                                        key={item.id}
                                                        className={`flex cursor-pointer items-center justify-between rounded-lg border p-3 transition-colors ${selectedIds.includes(item.id) ? 'border-primary/50 bg-primary/5' : 'border-slate-100 hover:bg-slate-50'}`}
                                                    >
                                                        <div className="flex items-center gap-3">
                                                            <div
                                                                className={`rounded-lg p-2 ${item.bg}`}
                                                            >
                                                                <Icon
                                                                    className={`h-4 w-4 ${item.color}`}
                                                                />
                                                            </div>
                                                            <span className="text-sm font-semibold text-slate-700">
                                                                {item.title}
                                                            </span>
                                                        </div>
                                                        <Switch
                                                            checked={selectedIds.includes(
                                                                item.id,
                                                            )}
                                                            onCheckedChange={() =>
                                                                toggleShortcut(
                                                                    item.id,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ),
                            )}
                        </ScrollArea>
                    </DialogContent>
                </Dialog>
            </div>

            {visibleShortcuts.length === 0 ? (
                <div className="flex flex-1 flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/50">
                    <Settings className="mb-2 h-8 w-8 text-slate-300" />
                    <p className="text-sm font-medium text-slate-500">
                        No has seleccionado ningún acceso rápido.
                    </p>
                    <p className="text-xs text-slate-400">
                        Usa el ícono de engranaje para configurar.
                    </p>
                </div>
            ) : (
                <div className="lg:grid-cols-auto-fit min-[250px] grid flex-1 grid-cols-2 gap-4 md:grid-cols-4">
                    {visibleShortcuts.map((shortcut) => {
                        const Icon = shortcut.icon || FallbackIcon;
                        return (
                            <Link
                                key={shortcut.id}
                                href={shortcut.href}
                                className="block h-full min-h-[120px]"
                            >
                                <Card
                                    className={`group h-full cursor-pointer border border-slate-100 bg-white/90 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)] backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-[0_8px_30px_rgb(0,0,0,0.08)] ${shortcut.hoverBorder}`}
                                >
                                    <CardContent className="relative flex h-full flex-col items-center justify-center gap-3 overflow-hidden p-5 text-center">
                                        <div className="pointer-events-none absolute -top-4 -right-4 opacity-[0.02] transition-opacity duration-500 group-hover:opacity-[0.05]">
                                            <Icon className="h-24 w-24 -rotate-12 transform transition-transform duration-700 ease-out group-hover:rotate-0" />
                                        </div>
                                        <div
                                            className={`rounded-2xl p-4 ${shortcut.bg} relative z-10 shadow-sm transition-transform duration-300 group-hover:scale-110`}
                                        >
                                            <Icon
                                                className={`h-8 w-8 ${shortcut.color}`}
                                            />
                                        </div>
                                        <h3 className="relative z-10 text-sm font-bold text-slate-700 group-hover:text-slate-900">
                                            {shortcut.title}
                                        </h3>
                                    </CardContent>
                                </Card>
                            </Link>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
