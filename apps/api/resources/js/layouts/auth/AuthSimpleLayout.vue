<script setup lang="ts">
// Ecrãs de acesso: no computador, painel da marca à esquerda e formulário à direita; no telemóvel, só o formulário.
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
    <div class="grid min-h-svh bg-background text-foreground lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
        <aside class="relative hidden flex-col justify-between overflow-hidden bg-primary p-12 text-primary-foreground lg:flex" aria-label="QMenu">
            <Link :href="route('home')" class="flex items-center gap-2.5 font-display text-2xl font-bold">
                <AppLogoIcon class="size-9" />
                QMenu
            </Link>
            <div class="grid max-w-md gap-6">
                <p class="font-display text-[40px] font-bold leading-[1.05] tracking-tight">O menu, os pedidos e a conta, no telemóvel do cliente.</p>
                <ul class="grid gap-3 text-lg">
                    <li class="flex items-center gap-3"><span class="grid size-7 place-items-center rounded-full bg-qm-accent text-sm font-bold text-qm-on-accent" aria-hidden="true">✓</span>Sem app para instalar: lê o QR e pede</li>
                    <li class="flex items-center gap-3"><span class="grid size-7 place-items-center rounded-full bg-qm-accent text-sm font-bold text-qm-on-accent" aria-hidden="true">✓</span>MB WAY, cartão e divisão da conta</li>
                    <li class="flex items-center gap-3"><span class="grid size-7 place-items-center rounded-full bg-qm-accent text-sm font-bold text-qm-on-accent" aria-hidden="true">✓</span>14 dias grátis, sem cartão</li>
                </ul>
            </div>
            <p class="text-sm opacity-70">Feito em Portugal para restaurantes, cafés e pastelarias.</p>
            <!-- Q decorativo da marca -->
            <AppLogoIcon class="pointer-events-none absolute -bottom-24 -right-24 size-96 opacity-[0.06]" aria-hidden="true" />
        </aside>

        <main class="flex flex-col items-center justify-center px-5 py-10 sm:px-10">
            <div class="grid w-full max-w-sm gap-8">
                <Link :href="route('home')" class="flex items-center justify-center gap-2 font-display text-xl font-bold lg:hidden">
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
