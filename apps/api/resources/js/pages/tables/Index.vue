<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Row = { id: number; label: string; is_active: boolean; in_use: boolean; qr_url: string; qr: string };
const props = defineProps<{ service: 'mesa' | 'balcao'; tables: Row[] }>();
const page = usePage<SharedData>();

const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
watch(
    () => page.props.flash,
    (f) => {
        const text = f?.error ?? f?.success;
        if (text) {
            notice.value = { type: f?.error ? 'error' : 'success', text };
            setTimeout(() => (notice.value = null), 4500);
        }
    },
    { immediate: true, deep: true },
);

const add = useForm({ labels: '' });
const create = () => add.post('/mesas', { preserveScroll: true, onSuccess: () => add.reset() });

const selected = ref<number[]>([]);
const active = computed(() => props.tables.filter((t) => t.is_active));
const allSelected = computed(() => active.value.length > 0 && selected.value.length === active.value.length);
const toggleAll = () => (selected.value = allSelected.value ? [] : active.value.map((t) => t.id));
const printUrl = computed(() => (selected.value.length ? `/mesas/imprimir?mesas=${selected.value.join(',')}` : '/mesas/imprimir'));

const setActive = (t: Row) => router.patch(`/mesas/${t.id}`, { is_active: !t.is_active }, { preserveScroll: true });

// Trocar o QR invalida o cartão impresso: confirma no próprio botão.
const confirming = ref<number | null>(null);
function rotate(t: Row) {
    if (confirming.value !== t.id) {
        confirming.value = t.id;
        setTimeout(() => confirming.value === t.id && (confirming.value = null), 4000);
        return;
    }
    confirming.value = null;
    router.post(`/mesas/${t.id}/trocar-qr`, {}, { preserveScroll: true });
}

const copied = ref<number | null>(null);
async function copy(t: Row) {
    try {
        await navigator.clipboard.writeText(t.qr_url);
        copied.value = t.id;
        setTimeout(() => (copied.value = null), 2000);
    } catch {
        notice.value = { type: 'error', text: 'Não foi possível copiar. Selecione o endereço e copie à mão.' };
    }
}
</script>

<template>
    <Head title="Mesas e QR" />
    <AppLayout :breadcrumbs="[{ title: 'Mesas e QR', href: '/mesas' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                <div class="flex flex-wrap items-baseline gap-4">
                    <h1 class="font-display text-[26px] font-bold tracking-tight">Mesas e QR</h1>
                    <span class="text-muted-foreground">{{ active.length }} ativas · {{ tables.length }} no total</span>
                </div>
                <a :href="printUrl" target="_blank" rel="noopener" class="rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground" :class="!active.length && 'pointer-events-none opacity-50'">
                    {{ selected.length ? `Imprimir ${selected.length} cartões` : 'Imprimir todos os cartões' }}
                </a>
            </header>

            <p v-if="service === 'balcao'" class="rounded-md bg-qm-accent-soft px-4 py-3 text-sm">
                Este restaurante serve ao balcão: os clientes pedem no endereço do restaurante, sem QR de mesa. As mesas só são precisas se também servir à mesa.
            </p>

            <form class="flex flex-wrap items-end gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border" @submit.prevent="create">
                <div class="grid min-w-[220px] flex-1 gap-1.5">
                    <label for="novas" class="font-semibold">Acrescentar mesas</label>
                    <input id="novas" v-model="add.labels" placeholder="12, E1 ou um intervalo como 1-20" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" :aria-invalid="!!add.errors.labels" aria-describedby="novas-erro" />
                    <p v-if="add.errors.labels" id="novas-erro" class="text-sm font-medium text-qm-danger">{{ add.errors.labels }}</p>
                </div>
                <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="add.processing || !add.labels.trim()">Acrescentar</button>
            </form>

            <p v-if="!tables.length" class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">
                Ainda não há mesas. Acrescente-as acima, por exemplo 1-12, e depois imprima os cartões com o QR.
            </p>

            <template v-else>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="allSelected" class="size-4 accent-[hsl(var(--primary))]" @change="toggleAll" />Selecionar todas as ativas para imprimir</label>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(230px,1fr))] gap-4">
                    <article
                        v-for="t in tables"
                        :key="t.id"
                        class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border"
                        :class="!t.is_active && 'opacity-60'"
                        :aria-label="`Mesa ${t.label}`"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <label class="flex items-center gap-2">
                                <input v-model="selected" type="checkbox" :value="t.id" :disabled="!t.is_active" class="size-4 accent-[hsl(var(--primary))]" :aria-label="`Imprimir mesa ${t.label}`" />
                                <span class="font-display text-[22px] font-bold leading-none">Mesa {{ t.label }}</span>
                            </label>
                            <span v-if="t.in_use" class="rounded-full bg-primary px-2 py-1 font-mono text-[11px] uppercase tracking-wider text-primary-foreground">Ocupada</span>
                            <span v-else-if="!t.is_active" class="rounded-full bg-secondary px-2 py-1 font-mono text-[11px] uppercase tracking-wider">Desativada</span>
                        </div>
                        <img :src="t.qr" :alt="`QR da mesa ${t.label}`" width="160" height="160" class="mx-auto size-40 rounded-md" />
                        <div class="flex items-center gap-2">
                            <code class="min-w-0 flex-1 select-all truncate rounded bg-background px-2 py-1 text-xs" :title="t.qr_url">{{ t.qr_url }}</code>
                            <button type="button" class="rounded-md px-2 py-1 text-xs font-semibold ring-1 ring-inset ring-border" @click="copy(t)">{{ copied === t.id ? 'Copiado' : 'Copiar' }}</button>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="rounded-md px-3 py-1.5 text-sm font-semibold ring-1 ring-inset"
                                :class="confirming === t.id ? 'bg-qm-danger-soft text-qm-danger ring-qm-danger' : 'ring-border hover:bg-secondary'"
                                @click="rotate(t)"
                            >
                                {{ confirming === t.id ? 'Confirmar: o cartão antigo deixa de funcionar' : 'Trocar QR' }}
                            </button>
                            <button type="button" class="rounded-md px-3 py-1.5 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-secondary" @click="setActive(t)">
                                {{ t.is_active ? 'Desativar' : 'Ativar' }}
                            </button>
                        </div>
                    </article>
                </div>
                <p class="text-sm text-muted-foreground">
                    Troque o QR se um cartão for fotografado e usado fora do restaurante. Uma mesa desativada mostra o menu mas não aceita pedidos.
                </p>
            </template>

            <div v-if="notice" role="status" class="fixed bottom-6 left-1/2 z-50 max-w-[min(480px,calc(100%-32px))] -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg" :class="notice.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'">
                {{ notice.text }}
            </div>
        </div>
    </AppLayout>
</template>
