import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { sorteo } from '@/routes';
import cuentas from '@/routes/cuentas';
import pantalla from '@/routes/pantalla';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Folder, Gift, MonitorPlay, Tv, UserCog, Users } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Sorteos',
        href: '/sorteo',
        icon: Folder,
    },
    {
        title: 'Premios',
        href: '/premios',
        icon: Gift,
    },
    {
        title: 'Participantes',
        href: '/participantes',
        icon: Users,
    },
    {
        title: 'Pantalla',
        href: '/pantalla',
        icon: MonitorPlay,
    },
];

/** Solo para el administrador: el servidor rechaza a los demás de todos modos. */
const administracionNavItems: NavItem[] = [
    {
        title: 'Cuentas',
        href: cuentas.index(),
        icon: UserCog,
    },
];

/** Se abren en una pestaña nueva. */
const footerNavItems: NavItem[] = [
    {
        title: 'Pantalla del sorteo',
        href: pantalla.enVivo(),
        icon: Tv,
    },
];

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const items = auth.user?.es_administrador
        ? [...mainNavItems, ...administracionNavItems]
        : mainNavItems;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={sorteo()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
