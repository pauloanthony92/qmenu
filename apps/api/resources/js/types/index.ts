import type { LucideIcon } from 'lucide-vue-next';

export interface Auth {
    user: User;
    email_verified: boolean;
    is_super_admin: boolean;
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
    /** Nome da prop partilhada com um contador (ex.: reservas por responder). */
    badge?: 'pending_reservations';
}

export interface CurrentRestaurant {
    id: number;
    name: string;
    slug: string;
    service: 'mesa' | 'balcao';
    confirm_orders: boolean;
    site_url: string;
    role: 'owner' | 'manager' | 'staff' | 'kitchen' | null;
}

export interface Onboarding {
    steps: { key: string; title: string; done: boolean; href: string; optional: boolean }[];
    done: number;
    total: number;
    can_publish: boolean;
    blockers: string[];
    published: boolean;
}

export interface SharedData {
    onboarding: Onboarding | null;
    billing: { state: 'trial' | 'past_due' | 'suspended' | 'offline'; trial_days_left: number | null } | null;
    [key: string]: unknown;
    name: string;
    restaurant: CurrentRestaurant | null;
    restaurants: { id: number; name: string }[];
    flash: { success: string | null; error: string | null; selected?: number | null; recovery_codes?: string[] | null };
    quote: { message: string; author: string };
    auth: Auth;
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;

export type OrderStatus = 'awaiting_payment' | 'pending' | 'received' | 'preparing' | 'ready' | 'served' | 'cancelled';

export interface LiveOrder {
    id: string;
    number: number;
    status: OrderStatus;
    table: string | null;
    /** Encomenda para levantar: hora e nome. */
    pickup?: { time: string | null; name: string | null } | null;
    total_cents: number;
    placed_at: string;
    status_changed_at: string;
    items: { quantity: number; name: string; options: string[]; note: string | null }[];
}

export interface FloorTable {
    id: number;
    label: string;
    session_id: string | null;
    state: 'free' | 'in_progress' | 'ready' | 'served';
    total_cents: number;
    remaining_cents: number;
    last_order_at: string | null;
    opened_at: string | null;
}
