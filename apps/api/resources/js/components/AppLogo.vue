<script setup lang="ts">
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
    <div class="flex aspect-square size-8 items-center justify-center">
        <AppLogoIcon class="size-7 text-sidebar-foreground" />
    </div>
    <div class="ml-1 grid flex-1 text-left">
        <span class="truncate font-display text-lg font-bold leading-none tracking-tight">QMenu</span>
        <span v-if="restaurant" class="truncate text-xs text-sidebar-foreground/70">{{ restaurant.name }}</span>
    </div>
</template>
