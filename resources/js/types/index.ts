import type { LucideIcon } from 'lucide-vue-next';

export type Role = 'requester' | 'technician' | 'dispatcher' | 'admin';

export interface Auth {
    user: User;
    role: Role | null;
    is_staff: boolean;
    is_admin: boolean;
    is_technician: boolean;
    can_dispatch: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
    badge?: number | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: { success: string | null };
    pool_count: number | null;
    personnel_pending_count: number | null;
    notifications_unread: number;
    errors: Record<string, string>;
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    username: string;
    email: string | null;
    avatar?: string;
    role: Role;
    office_code: string | null;
    phone: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;
