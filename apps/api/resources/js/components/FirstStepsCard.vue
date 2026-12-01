<script setup lang="ts">
// Cartão no topo da Sala enquanto o menu não está publicado.
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<SharedData>();
const onboarding = computed(() => page.props.onboarding);
</script>

<template>
    <Link
        v-if="onboarding && !onboarding.published"
        href="/primeiros-passos"
        class="grid gap-2 rounded-xl bg-qm-accent-soft p-4 ring-1 ring-inset ring-qm-accent/40 hover:ring-qm-accent"
    >
        <span class="flex flex-wrap items-baseline justify-between gap-2">
            <b>Primeiros passos · {{ onboarding.done }} de {{ onboarding.total }}</b>
            <span class="text-sm font-semibold underline">Continuar</span>
        </span>
        <span class="h-1.5 overflow-hidden rounded-full bg-background" aria-hidden="true">
            <span class="block h-full bg-primary" :style="{ width: `${(onboarding.done / onboarding.total) * 100}%` }" />
        </span>
        <span class="text-sm text-muted-foreground">O seu menu ainda não está publicado.</span>
    </Link>
</template>
