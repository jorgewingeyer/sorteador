import { InertiaLinkProps } from '@inertiajs/react';
import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    sidebarOpen: boolean;
    /** Diseños de la pantalla pública, para los selectores del panel. Vacía sin sesión. */
    disenosPantalla: { value: string; label: string }[];
    /** Resultado de la última acción, que el servidor deja en la sesión. */
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    /** El administrador de cuentas: el único que ve la sección Cuentas. */
    es_administrador: boolean;
    /** Tiene una contraseña generada por el sistema y debe cambiarla antes de usar el panel. */
    debe_cambiar_contrasena: boolean;
    desactivada_en: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
