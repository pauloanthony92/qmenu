<script setup lang="ts">
// Primeiros passos de um restaurante novo, até publicar o menu.
import AppLayout from '@/layouts/AppLayout.vue';
import type { Onboarding, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ progress: Onboarding; preview_url: string; site_url: string }>();
const page = usePage<SharedData>();
const publishing = ref(false);
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.publish ?? null);

const HINTS: Record<string, string> = {
    details: 'Nome, endereço e horário. Pode mudar o horário a qualquer momento.',
    menu: 'Troque os pratos de exemplo pelos seus, com preços, fotos e alergénios.',
    appearance: 'Escolha o template, as cores, o logótipo e uma foto de capa.',
    tables: 'Imprima os cartões com o QR de cada mesa.',
    payments: 'Ligue os pagamentos pela QMenu, ou deixe os clientes pagarem ao empregado por agora.',
    publish: 'Põe o menu no ar no seu endereço.',
};

const publish = () => router.post('/publicar', {}, { onStart: () => (publishing.value = true), onFinish: () => (publishing.value = false) });
</script>

<template>
    <Head title="Primeiros passos" />
    <AppLayout :breadcrumbs="[{ title: 'Primeiros passos', href: '/primeiros-passos' }]">
        <div class="flex max-w-3xl flex-col gap-6 p-4 md:p-6">
            <header class="grid gap-3 border-b border-border pb-4">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h1 class="font-display text-[26px] font-bold tracking-tight">Primeiros passos</h1>
                    <span class="font-mono text-sm text-muted-foreground">{{ progress.done }} de {{ progress.total }}</span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-secondary" aria-hidden="true">
                    <div class="h-full bg-primary transition-all" :style="{ width: `${(progress.done / progress.total) * 100}%` }" />
                </div>
                <p class="text-muted-foreground">
                    O seu menu ainda não está publicado. Veja como está na
                    <a :href="preview_url" target="_blank" rel="noopener" class="font-semibold underline">pré-visualização</a>.
                </p>
            </header>

            <ol class="grid gap-2">
                <li v-for="(s, i) in progress.steps" :key="s.key" class="grid grid-cols-[32px_1fr_auto] items-center gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                    <span
                        class="grid size-8 place-items-center rounded-full font-mono text-sm font-semibold"
                        :class="s.done ? 'bg-qm-success-soft text-qm-success' : 'bg-secondary text-foreground'"
                        :aria-label="s.done ? 'Feito' : 'Por fazer'"
                        >{{ s.done ? '✓' : i + 1 }}</span
                    >
                    <div class="min-w-0">
                        <b>{{ s.title }}</b><small v-if="s.optional" class="ml-2 text-muted-foreground">opcional</small>
                        <p class="text-sm text-muted-foreground">{{ HINTS[s.key] }}</p>
                    </div>
                    <Link v-if="s.key !== 'publish'" :href="s.href" class="rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-secondary">{{ s.done ? 'Rever' : 'Abrir' }}</Link>
                    <button
                        v-else
                        type="button"
                        class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                        :disabled="!progress.can_publish || publishing"
                        @click="publish"
                    >
                        {{ publishing ? 'A publicar…' : 'Publicar' }}
                    </button>
                </li>
            </ol>

            <div v-if="!progress.can_publish || error" class="rounded-md bg-qm-accent-soft px-4 py-3 text-sm" role="status">
                <b>Para publicar falta:</b>
                <ul class="mt-1 list-disc pl-5">
                    <li v-for="b in progress.blockers" :key="b">{{ b }}</li>
                </ul>
                <Link v-if="progress.blockers.includes('Confirme o seu email.')" href="/email/verification-notification" method="post" as="button" class="mt-2 font-semibold underline">
                    Enviar de novo o email de confirmação
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
