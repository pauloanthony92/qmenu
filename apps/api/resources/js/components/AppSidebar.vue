<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import RestaurantSwitcher from '@/components/RestaurantSwitcher.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { BookOpen, CalendarDays, ChefHat, Clock, ShoppingBag, MessageCircle, Palette, Share2, Receipt, ShieldCheck, CreditCard, ExternalLink, LayoutGrid, QrCode } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();

const mainNavItems: NavItem[] = [
    { title: 'Sala', href: '/pedidos/sala', icon: LayoutGrid },
    { title: 'Cozinha', href: '/pedidos/cozinha', icon: ChefHat },
    { title: 'Encomendas', href: '/encomendas', icon: ShoppingBag },
    { title: 'Reservas', href: '/reservas', icon: CalendarDays, badge: 'pending_reservations' },
    { title: 'Menu', href: '/menu', icon: BookOpen },
    { title: 'Aparência', href: '/aparencia', icon: Palette },
    { title: 'Redes e avaliações', href: '/redes', icon: Share2 },
    { title: 'Clientes WhatsApp', href: '/clientes-whatsapp', icon: MessageCircle },
    { title: 'Mesas e QR', href: '/mesas', icon: QrCode },
    { title: 'Horário', href: '/horario', icon: Clock },
    { title: 'Pagamentos e faturação', href: '/pagamentos', icon: CreditCard },
    { title: 'Mensalidade', href: '/mensalidade', icon: Receipt },
];

const footerNavItems = computed<NavItem[]>(() => [
    ...(page.props.restaurant ? [{ title: 'Ver menu público', href: page.props.restaurant.site_url, icon: ExternalLink }] : []),
    ...(page.props.auth?.is_super_admin ? [{ title: 'Admin QMenu', href: '/admin', icon: ShieldCheck }] : []),
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <RestaurantSwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
