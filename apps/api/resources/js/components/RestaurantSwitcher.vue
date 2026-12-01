<script setup lang="ts">
// Cabeçalho da barra lateral: logótipo e restaurante atual. Com 2+ restaurantes na equipa, abre a lista para trocar.
import AppLogo from '@/components/AppLogo.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import type { SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Plus } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();
const restaurants = computed(() => page.props.restaurants ?? []);
const currentId = computed(() => page.props.restaurant?.id);

const switchTo = (id: number) => {
    if (id !== currentId.value) router.post(`/restaurante/${id}`);
};
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu v-if="restaurants.length">
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton size="lg" class="data-[state=open]:bg-sidebar-accent" aria-label="Trocar de restaurante">
                        <AppLogo />
                        <ChevronsUpDown class="ml-auto size-4" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent class="w-[--radix-dropdown-menu-trigger-width] min-w-56 rounded-lg" side="bottom" align="start" :side-offset="4">
                    <DropdownMenuLabel class="text-xs text-muted-foreground">Restaurantes</DropdownMenuLabel>
                    <DropdownMenuItem v-for="r in restaurants" :key="r.id" class="gap-2" @select="switchTo(r.id)">
                        <span class="flex-1 truncate">{{ r.name }}</span>
                        <Check v-if="r.id === currentId" class="size-4" aria-label="atual" />
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem class="gap-2" @select="router.visit('/registo/restaurante')">
                        <Plus class="size-4" />
                        <span>Novo restaurante</span>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <SidebarMenuButton v-else size="lg" as-child>
                <Link href="/pedidos/sala">
                    <AppLogo />
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
