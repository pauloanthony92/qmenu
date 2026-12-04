<script setup lang="ts">
// Cabeçalho da barra lateral: logótipo da QMenu (versão creme, sobre o verde) e o restaurante atual.
// Com a barra recolhida, só o símbolo.
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Props {
    class?: string;
}

defineProps<Props>();
const page = usePage<SharedData>();
const restaurant = computed(() => page.props.restaurant);
</script>

<template>
    <div class="hidden aspect-square size-8 items-center justify-center group-data-[collapsible=icon]:flex">
        <AppLogoIcon class="size-7 text-sidebar-foreground" />
    </div>
    <div class="grid min-w-0 flex-1 gap-0.5 text-left group-data-[collapsible=icon]:hidden">
        <img src="/images/qmenu-logo-branco.svg?v=3" alt="QMenu" width="82" height="24" class="h-6 w-auto justify-self-start" />
        <span v-if="restaurant" class="truncate text-xs text-sidebar-foreground/70">{{ restaurant.name }}</span>
    </div>
</template>
