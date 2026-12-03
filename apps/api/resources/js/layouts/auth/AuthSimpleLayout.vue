<script setup lang="ts">
// Ecrãs de acesso: formulário num cartão verde, sobre uma foto de restaurante a 80% de opacidade.
// Com `wide` (registo), o cartão fica na horizontal no computador: apresentação à esquerda, formulário à direita.
import { Link } from '@inertiajs/vue3';

defineProps<{
    title?: string;
    description?: string;
    step?: number;
    wide?: boolean;
}>();

const STEPS = ['Conta', 'Restaurante', 'Horário'];
</script>

<template>
    <div class="relative grid min-h-svh place-items-center bg-primary px-4 py-10 text-foreground">
        <!-- Fundo: sala de restaurante a 80% sobre o verde da marca -->
        <img src="/images/restaurante.webp" alt="" aria-hidden="true" class="pointer-events-none fixed inset-0 size-full object-cover opacity-80" />
        <!-- Véu da marca por cima da foto: verde e preto (carvão) -->
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 bg-[#0F3340]/60" />
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 bg-gradient-to-b from-[#24231F]/20 via-[#24231F]/40 to-[#24231F]/70" />

        <main
            class="qm-on-green relative grid w-full gap-7 rounded-2xl bg-[#0F3340]/95 p-6 shadow-2xl ring-1 ring-white/10 backdrop-blur-sm sm:p-8"
            :class="wide ? 'max-w-md md:max-w-4xl md:grid-cols-2 md:items-center md:gap-12 md:p-10' : 'max-w-md'"
        >
            <div class="grid gap-7" :class="wide && 'md:content-center md:border-r md:border-white/10 md:pr-12'">
                <Link :href="route('home')" class="justify-self-center" :class="wide && 'md:justify-self-start'" aria-label="QMenu">
                    <img src="/images/qmenu-logo-branco.svg?v=2" alt="QMenu" width="196" height="48" class="h-12 w-auto" />
                </Link>

                <ol v-if="step" class="grid grid-cols-3 gap-2" aria-label="Passos do registo">
                    <li v-for="(s, i) in STEPS" :key="s" class="grid gap-1.5" :aria-current="i + 1 === step ? 'step' : undefined">
                        <span class="h-1.5 rounded-full" :class="i + 1 <= step ? 'bg-primary' : 'bg-secondary'" />
                        <span class="text-xs" :class="i + 1 === step ? 'font-semibold' : 'text-muted-foreground'">{{ i + 1 }} {{ s }}</span>
                    </li>
                </ol>

                <header class="grid gap-2">
                    <h1 class="font-display font-bold leading-tight tracking-tight" :class="wide ? 'text-[28px] md:text-[36px]' : 'text-[28px]'">{{ title }}</h1>
                    <p v-if="description" class="text-muted-foreground" :class="wide && 'md:text-lg'">{{ description }}</p>
                </header>

                <slot name="aside" />
            </div>

            <div v-if="wide" class="grid gap-7">
                <slot />
            </div>
            <slot v-else />
        </main>
    </div>
</template>
