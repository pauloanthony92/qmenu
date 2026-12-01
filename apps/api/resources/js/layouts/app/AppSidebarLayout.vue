<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import BillingBanner from '@/components/BillingBanner.vue';
import EmailBanner from '@/components/EmailBanner.vue';
import LiveEvents from '@/components/LiveEvents.vue';
import MobileBottomNav from '@/components/MobileBottomNav.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <EmailBanner />
            <BillingBanner />
            <slot />
            <!-- Espaço para o menu inferior no telemóvel -->
            <div class="h-20 md:hidden" aria-hidden="true"></div>
            <MobileBottomNav />
            <LiveEvents />
        </AppContent>
    </AppShell>
</template>
