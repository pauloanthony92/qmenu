<script setup lang="ts">
import FirstStepsCard from '@/components/FirstStepsCard.vue';
import LiveHeader from '@/components/orders/LiveHeader.vue';
import { money, since, useLiveOrders } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import type { FloorTable, LiveOrder } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    service: 'mesa' | 'balcao';
    calls: { id: number; table: string; created_at: string }[];
    payment_requests: { id: string; table: string; method: 'cash' | 'terminal'; amount_cents: number; created_at: string }[];
    tables: FloorTable[];
    ready: LiveOrder[];
    kpis: { open_tables: number; total_tables: number; in_kitchen: number; open_cents: number; sales_today_cents: number };
}>();

const { now } = useLiveOrders();
const answering = ref<number | null>(null);
function answer(id: number) {
    answering.value = id;
    router.post(`/pedidos/chamadas/${id}/atendido`, {}, { preserveScroll: true, onFinish: () => (answering.value = null) });
}

const count = (o: { items: { quantity: number }[] }) => o.items.reduce((a, i) => a + i.quantity, 0);

const STATE = {
    free: { label: 'Livre', pill: 'bg-secondary text-foreground', ring: 'ring-border' },
    in_progress: { label: 'Em curso', pill: 'bg-primary text-primary-foreground', ring: 'ring-2 ring-primary' },
    ready: { label: 'Pronto a servir', pill: 'bg-qm-success-soft text-qm-success', ring: 'ring-2 ring-qm-success' },
    served: { label: 'Servida', pill: 'bg-secondary text-foreground', ring: 'ring-border' },
} as const;

// "Pago fora da app": dinheiro, terminal ou MB WAY direto (a fatura sai da caixa do restaurante).
const METHODS = [
    ['cash', 'Dinheiro'],
    ['terminal', 'Multibanco / terminal'],
    ['mbway_direct', 'MB WAY direto'],
    ['other', 'Outro'],
] as const;
const paying = ref<FloorTable | null>(null);
const payForm = ref<{ method: string; part: boolean; euros: string; error: string; sending: boolean }>({ method: 'cash', part: false, euros: '', error: '', sending: false });
function openPay(t: FloorTable) {
    paying.value = t;
    payForm.value = { method: 'cash', part: false, euros: '', error: '', sending: false };
}
function submitPay() {
    const t = paying.value;
    if (!t) return;
    const f = payForm.value;
    let amount_cents: number | undefined;
    if (f.part) {
        amount_cents = Math.round(Number(f.euros.replace(',', '.')) * 100);
        if (!amount_cents || amount_cents < 1 || amount_cents > t.remaining_cents) {
            f.error = `Indique um valor até ${money(t.remaining_cents)}.`;
            return;
        }
    }
    f.sending = true;
    router.post(
        `/pedidos/contas/${t.session_id}/pago-fora`,
        { method: f.method, amount_cents },
        {
            preserveScroll: true,
            onError: (e) => (f.error = e.amount_cents ?? e.method ?? 'Não foi possível registar.'),
            onSuccess: () => (paying.value = null),
            onFinish: () => (f.sending = false),
        },
    );
}

// O cliente avisou pela app que vai pagar ao empregado: confirmar que recebeu (ou não).
const answeringPayment = ref<string | null>(null);
const HOW = { cash: 'em dinheiro', terminal: 'no terminal' } as const;
function paymentAnswer(id: string, received: boolean) {
    answeringPayment.value = id;
    router.post(`/pedidos/pagamentos/${id}/${received ? 'recebido' : 'nao-recebido'}`, {}, { preserveScroll: true, onFinish: () => (answeringPayment.value = null) });
}

const busy = ref<string | null>(null);
function serve(o: LiveOrder) {
    busy.value = o.id;
    router.post(`/pedidos/${o.id}/estado`, { status: 'served' }, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

// Fechar a conta pede confirmação no próprio botão (sem janelas do browser).
const confirming = ref<string | null>(null);
function closeTable(t: FloorTable) {
    if (confirming.value !== t.session_id) {
        confirming.value = t.session_id;
        setTimeout(() => confirming.value === t.session_id && (confirming.value = null), 4000);
        return;
    }
    confirming.value = null;
    router.post(`/pedidos/contas/${t.session_id}/fechar`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Sala" />
    <AppLayout :breadcrumbs="[{ title: 'Pedidos ao vivo', href: '/pedidos/sala' }, { title: 'Sala', href: '/pedidos/sala' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <FirstStepsCard />
            <LiveHeader current="sala" />

            <section v-if="payment_requests.length" class="grid gap-2" aria-labelledby="pagamentos-titulo" aria-live="polite">
                <h2 id="pagamentos-titulo" class="sr-only">Clientes a pagar ao empregado</h2>
                <div
                    v-for="r in payment_requests"
                    :key="r.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-qm-success-soft px-4 py-3 ring-1 ring-inset ring-qm-success"
                    role="alert"
                >
                    <span class="font-semibold text-qm-success">
                        <b class="font-display text-lg">Mesa {{ r.table }}</b> vai pagar {{ money(r.amount_cents) }} {{ HOW[r.method] }}
                        <span class="font-normal">· {{ since(r.created_at, now) }}</span>
                    </span>
                    <span class="flex gap-2">
                        <button
                            type="button"
                            class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60"
                            :disabled="answeringPayment === r.id"
                            @click="paymentAnswer(r.id, true)"
                        >
                            Recebido
                        </button>
                        <button type="button" class="min-h-11 rounded-md px-3 font-semibold ring-1 ring-inset ring-border" :disabled="answeringPayment === r.id" @click="paymentAnswer(r.id, false)">
                            Não recebido
                        </button>
                    </span>
                </div>
            </section>

            <section v-if="calls.length" class="grid gap-2" aria-labelledby="chamadas-titulo" aria-live="polite">
                <h2 id="chamadas-titulo" class="sr-only">Chamadas dos clientes</h2>
                <div
                    v-for="c in calls"
                    :key="c.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-qm-accent-soft px-4 py-3 ring-1 ring-inset ring-qm-accent"
                    role="alert"
                >
                    <span class="font-semibold text-qm-accent-text">
                        <b class="font-display text-lg">Mesa {{ c.table }}</b> chama o empregado
                        <span class="font-normal">· {{ since(c.created_at, now) }}</span>
                    </span>
                    <button
                        type="button"
                        class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60"
                        :disabled="answering === c.id"
                        @click="answer(c.id)"
                    >
                        Atendido
                    </button>
                </div>
            </section>

            <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Resumo de hoje">
                <div class="grid gap-1 rounded-xl bg-card px-4 py-3.5 ring-1 ring-inset ring-border">
                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Mesas abertas</span>
                    <b class="font-display text-[28px] leading-none tabular-nums">{{ kpis.open_tables }}<span class="text-base text-muted-foreground"> / {{ kpis.total_tables }}</span></b>
                </div>
                <div class="grid gap-1 rounded-xl bg-card px-4 py-3.5 ring-1 ring-inset ring-border">
                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Pedidos na cozinha</span>
                    <b class="font-display text-[28px] leading-none tabular-nums">{{ kpis.in_kitchen }}</b>
                </div>
                <div class="grid gap-1 rounded-xl bg-card px-4 py-3.5 ring-1 ring-inset ring-border">
                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Em aberto nas mesas</span>
                    <b class="font-display text-[28px] leading-none tabular-nums">{{ money(kpis.open_cents) }}</b>
                </div>
                <div class="grid gap-1 rounded-xl bg-card px-4 py-3.5 ring-1 ring-inset ring-border">
                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Pedidos hoje</span>
                    <b class="font-display text-[28px] leading-none tabular-nums">{{ money(kpis.sales_today_cents) }}</b>
                </div>
            </section>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                <section aria-label="Mesas">
                    <p v-if="!tables.length" class="rounded-xl border-[1.5px] border-dashed border-border p-6 text-center text-sm text-muted-foreground">
                        Ainda não há mesas. As mesas e os QR configuram-se em Mesas e QR.
                    </p>
                    <div class="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] items-start gap-3 sm:items-stretch">
                        <article
                            v-for="t in tables"
                            :key="t.id"
                            class="grid content-start gap-2 rounded-xl p-3.5 ring-1 ring-inset"
                            :class="[STATE[t.state].ring, t.state === 'free' ? 'bg-transparent' : 'min-h-[132px] bg-card']"
                            :aria-label="`Mesa ${t.label}, ${STATE[t.state].label}`"
                        >
                            <span class="font-display text-[22px] font-bold leading-none">Mesa {{ t.label }}</span>
                            <span class="justify-self-start rounded-full px-2 py-1 font-mono text-[11px] font-medium uppercase tracking-wider" :class="STATE[t.state].pill">{{
                                STATE[t.state].label
                            }}</span>
                            <span v-if="t.last_order_at" class="text-[13px] text-muted-foreground">Último pedido {{ since(t.last_order_at, now) }}</span>
                            <div v-if="t.session_id" class="mt-auto flex flex-wrap items-center justify-between gap-2">
                                <span class="grid">
                                    <b class="tabular-nums">{{ money(t.total_cents) }}</b>
                                    <small v-if="t.remaining_cents < t.total_cents" class="tabular-nums text-muted-foreground">Falta {{ money(t.remaining_cents) }}</small>
                                </span>
                                <button
                                    v-if="t.remaining_cents > 0"
                                    type="button"
                                    class="whitespace-nowrap rounded-md bg-primary px-2.5 py-1.5 text-[13px] font-semibold text-primary-foreground"
                                    @click="openPay(t)"
                                >
                                    Pago fora da app
                                </button>
                                <button
                                    type="button"
                                    class="whitespace-nowrap rounded-md px-2.5 py-1.5 text-[13px] font-semibold ring-1 ring-inset"
                                    :class="confirming === t.session_id ? 'bg-qm-danger-soft text-qm-danger ring-qm-danger' : 'ring-border hover:bg-secondary'"
                                    @click="closeTable(t)"
                                >
                                    {{ confirming === t.session_id ? 'Confirmar' : 'Fechar conta' }}
                                </button>
                            </div>
                        </article>
                    </div>
                </section>

                <aside class="grid gap-4 xl:sticky xl:top-4" :class="ready.length ? 'order-first xl:order-none' : ''">
                    <section class="grid gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border" aria-labelledby="h-pr">
                        <h2 id="h-pr" class="flex items-center justify-between font-display text-lg font-bold">
                            Prontos a servir
                            <span class="rounded-full px-2 py-1 font-mono text-[11px] tabular-nums" :class="ready.length ? 'bg-qm-success-soft text-qm-success' : 'bg-secondary'">{{
                                ready.length
                            }}</span>
                        </h2>
                        <p v-if="!ready.length" class="text-[13px] text-muted-foreground">Nada à espera de ser servido.</p>
                        <div v-for="o in ready" :key="o.id" class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 border-t border-border pt-3 first-of-type:border-t-0 first-of-type:pt-0">
                            <b>{{ o.pickup ? `Encomenda ${o.pickup.name ?? ''} (${o.pickup.time})` : o.table ? `Mesa ${o.table}` : `Nº ${o.number}` }} · {{ count(o) }} {{ count(o) === 1 ? 'item' : 'itens' }}</b>
                            <button
                                type="button"
                                class="row-span-2 rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-60"
                                :disabled="busy === o.id"
                                @click="serve(o)"
                            >
                                Servido
                            </button>
                            <span class="text-[13px] text-muted-foreground">#{{ o.number }} · pronto {{ since(o.status_changed_at, now) }}</span>
                        </div>
                    </section>
                    <p class="px-1 text-[13px] text-muted-foreground">
                        "Pago fora da app" regista um pagamento em dinheiro ou no terminal e liberta a mesa quando a conta fica paga. "Fechar conta" liberta a mesa sem registar pagamento.
                    </p>
                </aside>
            </div>
        </div>
        <!-- Pago fora da app -->
        <div v-if="paying" class="fixed inset-0 z-50 grid place-items-end bg-black/40 sm:place-items-center" @click.self="paying = null">
            <form role="dialog" aria-modal="true" aria-labelledby="pago-fora-titulo" class="grid w-full max-w-md gap-4 rounded-t-2xl bg-card p-5 shadow-xl sm:rounded-2xl" @submit.prevent="submitPay">
                <header class="grid gap-1">
                    <h2 id="pago-fora-titulo" class="font-display text-2xl font-bold">Mesa {{ paying.label }} · pago fora da app</h2>
                    <p class="text-muted-foreground">Falta pagar <b class="tabular-nums text-foreground">{{ money(paying.remaining_cents) }}</b>. A fatura sai da sua caixa.</p>
                </header>
                <fieldset class="grid gap-2">
                    <legend class="mb-1 font-semibold">Como foi pago?</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="[value, label] in METHODS"
                            :key="value"
                            class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md px-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary"
                        >
                            <input v-model="payForm.method" type="radio" name="metodo" :value="value" class="accent-[hsl(var(--primary))]" />
                            {{ label }}
                        </label>
                    </div>
                </fieldset>
                <fieldset class="grid gap-2">
                    <legend class="mb-1 font-semibold">Quanto?</legend>
                    <label class="flex min-h-11 cursor-pointer items-center gap-2"
                        ><input v-model="payForm.part" type="radio" :value="false" class="accent-[hsl(var(--primary))]" /> Tudo ({{ money(paying.remaining_cents) }})</label
                    >
                    <label class="flex min-h-11 cursor-pointer items-center gap-2"><input v-model="payForm.part" type="radio" :value="true" class="accent-[hsl(var(--primary))]" /> Uma parte</label>
                    <input
                        v-if="payForm.part"
                        v-model="payForm.euros"
                        inputmode="decimal"
                        aria-label="Valor pago, em euros"
                        placeholder="0,00 €"
                        class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 tabular-nums"
                    />
                </fieldset>
                <p v-if="payForm.error" role="alert" class="text-sm font-medium text-qm-danger">{{ payForm.error }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" class="min-h-11 rounded-md font-semibold ring-1 ring-inset ring-border" @click="paying = null">Cancelar</button>
                    <button type="submit" class="min-h-11 rounded-md bg-primary font-semibold text-primary-foreground disabled:opacity-60" :disabled="payForm.sending">Registar</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
