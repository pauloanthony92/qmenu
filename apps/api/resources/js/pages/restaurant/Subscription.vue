<script setup lang="ts">
// Mensalidade da QMenu: estado, preço, dados de faturação, cartão e faturas.
import { money } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Billing = {
    state: 'exempt' | 'trial' | 'active' | 'past_due' | 'suspended' | 'offline' | 'admin_suspended';
    support_email: string;
    trial_days_left: number | null;
    trial_ends_at: string | null;
    paid_until: string | null;
    canceled: boolean;
    has_card: boolean;
    price: { net: number; vat: number; total: number };
    vat_rate: number;
    simulated: boolean;
};
type Invoice = { id: number; period: string; status: 'pending' | 'issued' | 'failed'; number: string | null; url: string | null; total_cents: number };
const props = defineProps<{ can_manage: boolean; subscription: Billing; details: Record<string, string>; invoices: Invoice[] }>();
const page = usePage<SharedData>();

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('pt-PT', { day: 'numeric', month: 'long' }) : '');
const status = computed(() => {
    const b = props.subscription;
    switch (b.state) {
        case 'admin_suspended':
            return { title: 'Suspenso pela QMenu', text: `Os pedidos e pagamentos pela QMenu estão desligados. Contacte-nos: ${b.support_email}.`, tone: 'danger' };
        case 'exempt':
            return { title: 'Isento', text: 'Restaurante de demonstração: não paga mensalidade.', tone: 'ok' };
        case 'trial':
            return {
                title: `Grátis até ${date(b.trial_ends_at)}`,
                text: b.has_card ? `Cartão adicionado. A primeira cobrança é a ${date(b.trial_ends_at)}.` : `Faltam ${b.trial_days_left} dias. Adicione um cartão para continuar a receber pedidos depois disso.`,
                tone: (b.trial_days_left ?? 99) <= 4 && !b.has_card ? 'warn' : 'ok',
            };
        case 'active':
            return b.canceled
                ? { title: 'Cancelada', text: `Continua ativa até ${date(b.paid_until)}. Depois, os pedidos desligam-se.`, tone: 'warn' }
                : { title: 'Ativa', text: b.paid_until ? `Próxima cobrança a ${date(b.paid_until)}.` : 'Mensalidade em dia.', tone: 'ok' };
        case 'past_due':
            return { title: 'Pagamento em falta', text: 'O último pagamento falhou. Atualize o cartão para evitar a suspensão.', tone: 'danger' };
        case 'suspended':
            return { title: 'Suspensa', text: 'O menu continua visível, mas os pedidos e pagamentos pela QMenu estão desligados. Adicione um cartão para voltar a ligar tudo.', tone: 'danger' };
        default:
            return { title: 'Fora do ar', text: 'O site saiu do ar. Nada foi apagado: ao pagar, volta tal como estava.', tone: 'danger' };
    }
});

const form = useForm({ ...props.details });
const REGIONS = [
    ['continente', 'Continente (IVA 23%)'],
    ['madeira', 'Madeira (IVA 22%)'],
    ['acores', 'Açores (IVA 16%)'],
] as const;
const detailsComplete = computed(() => ['legal_name', 'nif', 'billing_address', 'billing_postcode', 'billing_city'].every((k) => props.details[k]));
const saveDetails = () => form.put('/mensalidade/dados', { preserveScroll: true });
const busy = ref(false);
const addCard = () => router.post('/mensalidade/cartao', {}, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
const manage = () => router.post('/mensalidade/gerir');

const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
watch(
    () => page.props.flash,
    (f) => {
        const text = f?.error ?? f?.success;
        if (text) {
            notice.value = { type: f?.error ? 'error' : 'success', text };
            setTimeout(() => (notice.value = null), 5000);
        }
    },
    { immediate: true, deep: true },
);
const pageErrors = computed(() => page.props.errors as Record<string, string>);
</script>

<template>
    <Head title="Mensalidade" />
    <AppLayout :breadcrumbs="[{ title: 'Mensalidade', href: '/mensalidade' }]">
        <div class="flex max-w-3xl flex-col gap-6 p-4 md:p-6">
            <header class="border-b border-border pb-4">
                <h1 class="font-display text-[26px] font-bold tracking-tight">Mensalidade</h1>
                <p class="text-muted-foreground">
                    {{ money(subscription.price.net) }} + IVA por mês ({{ money(subscription.price.total) }} com IVA a {{ subscription.vat_rate }}%). Sem fidelização: cancela quando quiser.
                </p>
            </header>

            <p v-if="subscription.simulated" class="rounded-md bg-qm-accent-soft px-4 py-3 text-sm">Modo de demonstração: o cartão e as cobranças são simulados.</p>

            <section
                class="grid gap-3 rounded-xl p-5 ring-1 ring-inset"
                :class="status.tone === 'danger' ? 'bg-qm-danger-soft ring-qm-danger' : status.tone === 'warn' ? 'bg-qm-accent-soft ring-qm-accent' : 'bg-card ring-border'"
                aria-labelledby="h-estado"
            >
                <h2 id="h-estado" class="font-display text-[22px] font-bold">{{ status.title }}</h2>
                <p>{{ status.text }}</p>
                <p v-if="!can_manage" class="font-medium">Só o dono do restaurante pode tratar da mensalidade. Fale com ele. Entretanto, pode acabar o serviço em curso em Sala e Cozinha.</p>
                <div v-else-if="!['exempt', 'admin_suspended'].includes(subscription.state)" class="flex flex-wrap gap-3">
                    <button
                        v-if="!subscription.has_card"
                        type="button"
                        class="rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-50"
                        :disabled="busy || !detailsComplete"
                        @click="addCard"
                    >
                        {{ busy ? 'A abrir…' : 'Adicionar cartão' }}
                    </button>
                    <button
                        v-else
                        type="button"
                        class="rounded-md px-4 py-2.5 font-semibold ring-1 ring-inset"
                        :class="['past_due', 'suspended', 'offline'].includes(subscription.state) ? 'bg-primary text-primary-foreground ring-primary' : 'ring-border hover:bg-secondary'"
                        @click="manage"
                    >
                        {{ ['past_due', 'suspended', 'offline'].includes(subscription.state) ? 'Atualizar cartão' : 'Gerir cartão ou cancelar' }}
                    </button>
                </div>
                <p v-if="can_manage && !detailsComplete && subscription.state !== 'exempt'" class="text-sm text-muted-foreground">Preencha primeiro os dados de faturação, abaixo.</p>
                <p v-if="pageErrors.legal_name && !form.errors.legal_name" class="text-sm font-medium text-qm-danger">{{ pageErrors.legal_name }}</p>
            </section>

            <form v-if="can_manage && subscription.state !== 'exempt'" class="grid gap-4 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="saveDetails">
                <div>
                    <h2 class="font-display text-[22px] font-bold">Dados de faturação</h2>
                    <p class="text-sm text-muted-foreground">Vão na fatura da mensalidade, emitida pela QMenu e enviada por email.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5 sm:col-span-2">
                        <label for="b-nome" class="font-semibold">Nome fiscal</label>
                        <input id="b-nome" v-model="form.legal_name" placeholder="Ex.: Silva & Filhos, Lda" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        <p v-if="form.errors.legal_name" class="text-sm font-medium text-qm-danger">{{ form.errors.legal_name }}</p>
                    </div>
                    <div class="grid gap-1.5">
                        <label for="b-nif" class="font-semibold">NIF</label>
                        <input id="b-nif" v-model="form.nif" inputmode="numeric" maxlength="9" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 tabular-nums" />
                        <p v-if="form.errors.nif" class="text-sm font-medium text-qm-danger">{{ form.errors.nif }}</p>
                    </div>
                    <div class="grid gap-1.5">
                        <label for="b-regiao" class="font-semibold">Região fiscal</label>
                        <select id="b-regiao" v-model="form.billing_region" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3">
                            <option v-for="[v, l] in REGIONS" :key="v" :value="v">{{ l }}</option>
                        </select>
                    </div>
                    <div class="grid gap-1.5 sm:col-span-2">
                        <label for="b-morada" class="font-semibold">Morada fiscal</label>
                        <input id="b-morada" v-model="form.billing_address" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        <p v-if="form.errors.billing_address" class="text-sm font-medium text-qm-danger">{{ form.errors.billing_address }}</p>
                    </div>
                    <div class="grid gap-1.5">
                        <label for="b-cp" class="font-semibold">Código postal</label>
                        <input id="b-cp" v-model="form.billing_postcode" placeholder="1234-567" maxlength="8" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 tabular-nums" />
                        <p v-if="form.errors.billing_postcode" class="text-sm font-medium text-qm-danger">{{ form.errors.billing_postcode }}</p>
                    </div>
                    <div class="grid gap-1.5">
                        <label for="b-local" class="font-semibold">Localidade</label>
                        <input id="b-local" v-model="form.billing_city" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        <p v-if="form.errors.billing_city" class="text-sm font-medium text-qm-danger">{{ form.errors.billing_city }}</p>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing || !form.isDirty">
                        {{ form.processing ? 'A guardar…' : 'Guardar dados' }}
                    </button>
                </div>
            </form>

            <section v-if="invoices.length" class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" aria-labelledby="h-faturas">
                <h2 id="h-faturas" class="font-display text-[22px] font-bold">Faturas</h2>
                <div v-for="i in invoices" :key="i.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-border py-2 first-of-type:border-t-0">
                    <span class="first-letter:uppercase">{{ i.period }}</span>
                    <span class="tabular-nums">{{ money(i.total_cents) }}</span>
                    <a v-if="i.url" :href="i.url" target="_blank" rel="noopener" class="font-semibold underline">{{ i.number }}</a>
                    <span v-else class="text-sm text-muted-foreground">{{ i.status === 'failed' ? 'Em emissão (a QMenu foi avisada)' : 'Em emissão' }}</span>
                </div>
            </section>

            <div v-if="notice" role="status" class="fixed bottom-6 left-1/2 z-50 max-w-[min(480px,calc(100%-32px))] -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg" :class="notice.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'">
                {{ notice.text }}
            </div>
        </div>
    </AppLayout>
</template>
