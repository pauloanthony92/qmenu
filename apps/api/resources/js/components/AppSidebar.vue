<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, ChefHat, CreditCard, ExternalLink, LayoutGrid, QrCode } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();

const mainNavItems: NavItem[] = [
    { title: 'Sala', href: '/pedidos/sala', icon: LayoutGrid },
    { title: 'Cozinha', href: '/pedidos/cozinha', icon: ChefHat },
    { title: 'Menu', href: '/menu', icon: BookOpen },
    { title: 'Mesas e QR', href: '/mesas', icon: QrCode },
    { title: 'Pagamentos e faturação', href: '/pagamentos', icon: CreditCard },
];

const footerNavItems = computed<NavItem[]>(() =>
    page.props.restaurant ? [{ title: 'Ver menu público', href: page.props.restaurant.site_url, icon: ExternalLink }] : [],
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/pedidos/sala">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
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
