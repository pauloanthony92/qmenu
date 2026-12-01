<script setup lang="ts">
// Ecrãs de acesso: logótipo e formulário ao centro, em qualquer ecrã.
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Link } from '@inertiajs/vue3';

defineProps<{
    title?: string;
    description?: string;
    step?: number;
}>();

const STEPS = ['Conta', 'Restaurante', 'Horário'];
</script>

<template>
    <div class="grid min-h-svh bg-background text-foreground">

        <main class="flex flex-col items-center justify-center px-5 py-10 sm:px-10">
            <div class="grid w-full max-w-sm gap-8">
                <Link :href="route('home')" class="flex items-center justify-center gap-2 font-display text-xl font-bold">
                    <AppLogoIcon class="size-8" />
                    QMenu
                </Link>

                <ol v-if="step" class="grid grid-cols-3 gap-2" aria-label="Passos do registo">
                    <li v-for="(s, i) in STEPS" :key="s" class="grid gap-1.5" :aria-current="i + 1 === step ? 'step' : undefined">
                        <span class="h-1.5 rounded-full" :class="i + 1 <= step ? 'bg-primary' : 'bg-secondary'" />
                        <span class="text-xs" :class="i + 1 === step ? 'font-semibold' : 'text-muted-foreground'">{{ i + 1 }} {{ s }}</span>
                    </li>
                </ol>

                <header class="grid gap-2">
                    <h1 class="font-display text-[28px] font-bold leading-tight tracking-tight">{{ title }}</h1>
                    <p v-if="description" class="text-muted-foreground">{{ description }}</p>
                </header>

                <slot />
            </div>
        </main>
    </div>
</template>
