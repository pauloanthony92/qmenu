<script setup lang="ts">
// Ecrãs de acesso: formulário num cartão, sobre uma foto de restaurante a 80% de opacidade.
import { Link } from '@inertiajs/vue3';

defineProps<{
    title?: string;
    description?: string;
    step?: number;
}>();

const STEPS = ['Conta', 'Restaurante', 'Horário'];
</script>

<template>
    <div class="relative grid min-h-svh place-items-center bg-primary px-4 py-10 text-foreground">
        <!-- Fundo: sala de restaurante a 80% sobre o verde da marca -->
        <img src="/images/restaurante.webp" alt="" aria-hidden="true" class="pointer-events-none fixed inset-0 size-full object-cover opacity-80" />

        <main class="qm-on-green relative grid w-full max-w-md gap-7 rounded-2xl bg-[#173F35]/95 p-6 shadow-2xl ring-1 ring-white/10 backdrop-blur-sm sm:p-8">
            <Link :href="route('home')" class="justify-self-center" aria-label="QMenu">
                <img src="/images/qmenu-logo-branco.svg" alt="QMenu" width="196" height="48" class="h-12 w-auto" />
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
        </main>
    </div>
</template>
