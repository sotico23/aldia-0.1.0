import { Link, usePage } from '@inertiajs/react';
import { Settings, User } from 'lucide-react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import {
    mainNavItems,
    adminNavItems,
    filterNavItems,
} from '@/config/navigation';
import { dashboard } from '@/routes';
import AppLogo from './app-logo';

export function AppSidebar() {
    const page = usePage();
    const { auth } = page.props as {
        auth: {
            user: {
                id: number;
                permissions?: string[];
                is_trial_active?: boolean;
                roles?: string[];
            };
        };
    };
    const url = page.url;
    const { state, isMobile, openMobileLeft } = useSidebar();

    useEffect(() => {
        const noticeDismissed = localStorage.getItem(
            `sidebar_help_dismissed_${auth.user.id}`,
        );
        const sidebarClosed = isMobile
            ? !openMobileLeft
            : state === 'collapsed';

        if (noticeDismissed || !sidebarClosed) {
            return;
        }

        const noticeId = toast.info('El menú lateral está cerrado', {
            description:
                'Pulsa el botón de menú junto a Dashboard para ver las secciones y accesos.',
            duration: Infinity,
            action: {
                label: 'No mostrar más',
                onClick: () => {
                    localStorage.setItem(
                        `sidebar_help_dismissed_${auth.user.id}`,
                        'true',
                    );
                    toast.dismiss(noticeId);
                },
            },
        });

        return () => {
            toast.dismiss(noticeId);
        };
    }, [auth.user.id, isMobile, openMobileLeft, state, url]);

    const canViewWebConfig =
        auth.user.permissions?.includes('admin.web-settings.viewAny') ||
        auth.user.permissions?.includes('admin.configuracion.viewAny') ||
        auth.user.permissions?.some((p) => p === '*');

    const rawAllItems = [...mainNavItems, ...adminNavItems()].map((item) =>
        item.title === 'Pagos en Línea' && auth.user.roles?.includes('Master')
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

    const filteredItems = filterNavItems(rawAllItems, auth.user.permissions);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" className="h-18" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo sidebar />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={filteredItems} />
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild>
                            <Link href="/mi-informacion" prefetch>
                                <User className="size-4" />
                                <span>Mi Información</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    {auth.user.roles?.includes('Master') && (
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild>
                                <Link href="/configuracion-web/login-y-apk">
                                    <Settings className="size-4" />
                                    <span>Login y APK</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    )}
                    {canViewWebConfig && (
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild>
                                <Link href="/configuracion-web" prefetch>
                                    <Settings className="size-4" />
                                    <span>Configuración Web</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    )}
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}
