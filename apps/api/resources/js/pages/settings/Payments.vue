<script setup lang="ts">
import { money, since } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    stripe: { connected: boolean; charges_enabled: boolean; simulated: boolean };
    invoicing: { provider: 'invoicexpress' | 'moloni' | null; account: string | null; has_key: boolean; simulated: boolean };
    methods: string[];
    tips: number[];
    split: { equal: boolean; items: boolean };
    categories: { id: number; name: string; vat_rate: number }[];
    pending_invoices: { id: string; table: string | null; amount_cents: number; status: 'pending' | 'failed'; error: string | null; attempts: number; paid_at: string | null }[];
}>();

const page = usePage<SharedData>();
const flash = ref<{ type: 'success' | 'error'; text: string } | null>(null);
watch(
    () => page.props.flash,
    (f) => {
        const text = f?.error ?? f?.success;
        if (text) {
            flash.value = { type: f?.error ? 'error' : 'success', text };
            setTimeout(() => (flash.value = null), 4000);
        }
    },
    { immediate: true, deep: true },
);

const invoicingForm = useForm({ provider: props.invoicing.provider ?? 'invoicexpress', account: props.invoicing.account ?? '', api_key: '' });
const saveInvoicing = () => invoicingForm.put('/pagamentos/faturacao', { preserveScroll: true, onSuccess: () => invoicingForm.reset('api_key') });

const METHODS = [
    ['mbway', 'MB WAY', 'Pagamento com confirmação na app do banco'],
    ['card', 'Cartão', 'Visa e Mastercard, com 3-D Secure'],
    ['wallet', 'Apple Pay e Google Pay', 'Aparece só nos telemóveis compatíveis'],
    ['waiter', 'Pagar ao empregado', 'Terminal ou dinheiro. Fica sempre disponível'],
] as const;
const rules = useForm({
    methods: [...props.methods],
    tips: [...props.tips],
    split: { ...props.split },
    vat: Object.fromEntries(props.categories.map((c) => [c.id, c.vat_rate])) as Record<number, number>,
});
const tipsOn = ref(props.tips.length > 0);
const tipsText = computed({
    get: () => rules.tips.join(', '),
    set: (v: string) => (rules.tips = v.split(/[,\s]+/).map((x) => parseInt(x, 10)).filter((n) => n > 0 && n <= 30).slice(0, 3)),
});
const saveRules = () => {
    if (!tipsOn.value) rules.tips = [];
    rules.put('/pagamentos/regras', { preserveScroll: true });
};
const toggleMethod = (m: string) => {
    if (m === 'waiter') return;
    rules.methods = rules.methods.includes(m) ? rules.methods.filter((x) => x !== m) : [...rules.methods, m];
};
const retry = (id: string) => router.post(`/pagamentos/faturas/${id}/repetir`, {}, { preserveScroll: true });
const connectStripe = () => router.post('/pagamentos/stripe');
const now = Date.now();
</script>

<template>
    <Head title="Pagamentos e faturação" />
    <AppLayout :breadcrumbs="[{ title: 'Pagamentos e faturação', href: '/pagamentos' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <header class="border-b border-border pb-4">
                <h1 class="font-display text-[26px] font-bold tracking-tight">Pagamentos e faturação</h1>
            </header>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
                <!-- Faturação -->
                <section class="grid gap-5 rounded-xl bg-card p-6 ring-1 ring-inset ring-border" aria-labelledby="h-fat">
                    <div>
                        <h2 id="h-fat" class="font-display text-[22px] font-bold">Faturação</h2>
                        <p class="text-muted-foreground">
                            A fatura-recibo de cada pagamento é emitida pelo seu programa de faturação certificado. A QMenu envia os dados; não emite faturas.
                        </p>
                    </div>
                    <p v-if="invoicing.simulated" class="rounded-md bg-qm-accent-soft px-4 py-3 text-sm">
                        Modo de demonstração: as faturas são simuladas e não têm validade fiscal (QMENU_INVOICING=fake).
                    </p>

                    <form class="grid gap-4" @submit.prevent="saveInvoicing">
                        <fieldset class="grid gap-2 sm:grid-cols-2">
                            <legend class="mb-2 font-semibold">Programa de faturação</legend>
                            <label class="grid cursor-pointer grid-cols-[18px_1fr] items-center gap-3 rounded-md bg-background p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary">
                                <input v-model="invoicingForm.provider" type="radio" value="invoicexpress" class="accent-[hsl(var(--primary))]" />
                                <span class="grid"><b>InvoiceXpress</b><small class="text-muted-foreground">Certificado pela AT</small></span>
                            </label>
                            <label class="grid cursor-not-allowed grid-cols-[18px_1fr] items-center gap-3 rounded-md bg-background p-3 opacity-60 ring-1 ring-inset ring-border">
                                <input v-model="invoicingForm.provider" type="radio" value="moloni" disabled />
                                <span class="grid"><b>Moloni</b><small class="text-muted-foreground">Em breve</small></span>
                            </label>
                        </fieldset>
                        <div class="grid gap-1.5">
                            <label for="ix-conta" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">Nome da conta <small class="font-normal text-muted-foreground">o que aparece antes de .app.invoicexpress.com</small></label>
                            <input id="ix-conta" v-model.trim="invoicingForm.account" autocomplete="off" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" :aria-invalid="!!invoicingForm.errors.account" />
                            <p v-if="invoicingForm.errors.account" class="text-sm font-medium text-qm-danger">{{ invoicingForm.errors.account }}</p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="ix-chave" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">Chave da API <small class="font-normal text-muted-foreground">em Definições › API do InvoiceXpress</small></label>
                            <input id="ix-chave" v-model="invoicingForm.api_key" type="password" autocomplete="off" :placeholder="invoicing.has_key ? 'Guardada. Escreva só para trocar.' : ''" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" :aria-invalid="!!invoicingForm.errors.api_key" />
                            <p v-if="invoicingForm.errors.api_key || invoicingForm.errors.provider" class="text-sm font-medium text-qm-danger">{{ invoicingForm.errors.api_key || invoicingForm.errors.provider }}</p>
                            <p class="text-xs text-muted-foreground">A chave fica guardada cifrada e só serve para emitir faturas.</p>
                        </div>
                        <button type="submit" class="justify-self-start rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="invoicingForm.processing">
                            {{ invoicingForm.processing ? 'A testar a ligação…' : invoicing.provider ? 'Testar e guardar' : 'Testar e ligar' }}
                        </button>
                    </form>

                    <div class="grid gap-3 border-t border-border pt-5">
                        <h3 class="font-semibold">IVA por categoria</h3>
                        <table class="w-full">
                            <thead>
                                <tr class="font-mono text-[11px] uppercase tracking-wider text-muted-foreground">
                                    <th scope="col" class="py-2 text-left font-medium">Categoria</th>
                                    <th scope="col" class="py-2 text-right font-medium">Taxa</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="c in categories" :key="c.id" class="border-t border-border">
                                    <td class="py-2">{{ c.name }}</td>
                                    <td class="py-2 text-right">
                                        <select v-model.number="rules.vat[c.id]" :aria-label="`Taxa de IVA de ${c.name}`" class="min-h-10 rounded-md border-[1.5px] border-input bg-background px-2">
                                            <option :value="6">6%</option>
                                            <option :value="13">13%</option>
                                            <option :value="23">23%</option>
                                        </select>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-xs text-muted-foreground">
                            Na restauração, comida e a maioria das bebidas pagam 13%; bebidas alcoólicas, refrigerantes e sumos com açúcar pagam 23%. Confirme com o seu contabilista.
                        </p>
                        <button type="button" class="justify-self-start rounded-md bg-card px-4 py-2 font-semibold ring-[1.5px] ring-inset ring-border disabled:opacity-60" :disabled="rules.processing" @click="saveRules">Guardar taxas</button>
                    </div>

                    <div class="grid gap-3 border-t border-border pt-5">
                        <h3 class="font-semibold">Faturas por emitir</h3>
                        <p v-if="!pending_invoices.length" class="text-sm text-muted-foreground">Todas as faturas foram emitidas.</p>
                        <div v-for="p in pending_invoices" :key="p.id" class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 rounded-md px-4 py-3" :class="p.status === 'failed' ? 'bg-qm-danger-soft' : 'bg-secondary'">
                            <b>Mesa {{ p.table }} · {{ money(p.amount_cents) }}</b>
                            <button v-if="p.status === 'failed'" type="button" class="row-span-2 rounded-md bg-card px-3 py-2 text-sm font-semibold ring-1 ring-inset ring-border" @click="retry(p.id)">Tentar agora</button>
                            <span class="text-sm">{{ p.status === 'failed' ? `${p.error ?? 'O programa de faturação falhou.'} ${p.attempts} tentativas.` : `A emitir · pago ${since(p.paid_at, now)}` }}</span>
                        </div>
                    </div>
                </section>

                <!-- Pagamentos -->
                <section class="grid gap-5 rounded-xl bg-card p-6 ring-1 ring-inset ring-border" aria-labelledby="h-pag">
                    <div>
                        <h2 id="h-pag" class="font-display text-[22px] font-bold">Pagamentos</h2>
                        <p class="text-muted-foreground">O dinheiro vai direto para a conta Stripe do restaurante. A QMenu nunca o guarda.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 rounded-md bg-background p-4 ring-1 ring-inset ring-border">
                        <span class="grid size-10 place-items-center rounded-md bg-primary font-display font-bold text-primary-foreground">S</span>
                        <span class="grid min-w-[140px] flex-1">
                            <b>Stripe</b>
                            <small class="text-muted-foreground">{{
                                stripe.simulated ? 'Modo de demonstração: pagamentos simulados' : stripe.charges_enabled ? 'Pronto a receber pagamentos' : stripe.connected ? 'Registo por terminar' : 'Por ligar'
                            }}</small>
                        </span>
                        <span v-if="stripe.charges_enabled || stripe.simulated" class="rounded-full bg-qm-success-soft px-2 py-1 font-mono text-[11px] uppercase tracking-wider text-qm-success">Ligado</span>
                        <button v-else type="button" class="rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground" @click="connectStripe">
                            {{ stripe.connected ? 'Terminar registo' : 'Ligar o Stripe' }}
                        </button>
                    </div>
                    <button
                        v-if="!stripe.charges_enabled && !stripe.simulated && page.props.onboarding && !page.props.onboarding.published"
                        type="button"
                        class="justify-self-start text-sm font-semibold underline"
                        @click="router.post('/pagamentos/empregado', {}, { preserveScroll: true })"
                    >
                        Por agora, o cliente paga ao empregado
                    </button>

                    <form class="grid gap-5" @submit.prevent="saveRules">
                        <div class="grid gap-2">
                            <h3 class="font-semibold">Métodos</h3>
                            <label v-for="[key, name, hint] in METHODS" :key="key" class="flex items-center justify-between gap-3 border-b border-border py-2.5 last:border-b-0">
                                <span class="grid"><b>{{ name }}</b><small class="text-muted-foreground">{{ hint }}</small></span>
                                <input type="checkbox" role="switch" :checked="rules.methods.includes(key) || key === 'waiter'" :disabled="key === 'waiter'" class="size-5 accent-[hsl(var(--primary))]" @change="toggleMethod(key)" />
                            </label>
                            <p v-if="rules.errors.methods" class="text-sm font-medium text-qm-danger">{{ rules.errors.methods }}</p>
                        </div>
                        <div class="grid gap-2 border-t border-border pt-4">
                            <h3 class="font-semibold">Dividir a conta</h3>
                            <label class="flex items-center justify-between gap-3"><span>Partes iguais</span><input v-model="rules.split.equal" type="checkbox" role="switch" class="size-5 accent-[hsl(var(--primary))]" /></label>
                            <label class="flex items-center justify-between gap-3"><span>Por itens</span><input v-model="rules.split.items" type="checkbox" role="switch" class="size-5 accent-[hsl(var(--primary))]" /></label>
                        </div>
                        <div class="grid gap-2 border-t border-border pt-4">
                            <h3 class="font-semibold">Gorjeta</h3>
                            <label class="flex items-center justify-between gap-3"><span>Sugerir gorjeta (o padrão é sempre sem gorjeta)</span><input v-model="tipsOn" type="checkbox" role="switch" class="size-5 accent-[hsl(var(--primary))]" /></label>
                            <div v-if="tipsOn" class="grid gap-1.5">
                                <label for="tips" class="text-sm font-semibold">Percentagens sugeridas</label>
                                <input id="tips" v-model.lazy="tipsText" placeholder="5, 10" class="min-h-10 rounded-md border-[1.5px] border-input bg-background px-3" />
                            </div>
                        </div>
                        <button type="submit" class="justify-self-start rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="rules.processing">Guardar</button>
                    </form>
                </section>
            </div>

            <div
                v-if="flash"
                role="status"
                class="fixed bottom-6 left-1/2 z-50 max-w-[min(480px,calc(100%-32px))] -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg"
                :class="flash.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'"
            >
                {{ flash.text }}
            </div>
        </div>
    </AppLayout>
</template>
