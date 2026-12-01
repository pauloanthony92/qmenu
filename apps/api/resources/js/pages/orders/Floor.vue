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
    tables: FloorTable[];
    ready: LiveOrder[];
    kpis: { open_tables: number; total_tables: number; in_kitchen: number; open_cents: number; sales_today_cents: number };
}>();

// Chamada nova: um toque curto e vibração (no telemóvel), para a equipa reparar.
function ring() {
    try {
        const ctx = new AudioContext();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.15, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.6);
        osc.connect(gain).connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.6);
    } catch {}
    navigator.vibrate?.([200, 100, 200]);
}
const { now } = useLiveOrders(undefined, ring);
const answering = ref<number | null>(null);
function answer(id: number) {
    answering.value = id;
    router.post(`/pedidos/chamadas/${id}/atendido`, {}, { preserveScroll: true, onFinish: () => (answering.value = null) });
}

const STATE = {
    free: { label: 'Livre', pill: 'bg-secondary text-foreground', bar: 'bg-transparent' },
    in_progress: { label: 'Em curso', pill: 'bg-primary text-primary-foreground', bar: 'bg-primary' },
    ready: { label: 'Pronto a servir', pill: 'bg-qm-success-soft text-qm-success', bar: 'bg-qm-success' },
    served: { label: 'Servida', pill: 'bg-secondary text-foreground', bar: 'bg-muted-foreground/40' },
} as const;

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
                    <div class="grid grid-cols-[repeat(auto-fill,minmax(176px,1fr))] gap-3">
                        <article
                            v-for="t in tables"
                            :key="t.id"
                            class="relative grid min-h-[132px] content-start gap-2 overflow-hidden rounded-xl p-3.5 ring-1 ring-inset ring-border"
                            :class="t.state === 'free' ? 'bg-transparent' : 'bg-card'"
                            :aria-label="`Mesa ${t.label}, ${STATE[t.state].label}`"
                        >
                            <span class="absolute inset-y-0 left-0 w-1" :class="STATE[t.state].bar"></span>
                            <span class="font-display text-[22px] font-bold leading-none">Mesa {{ t.label }}</span>
                            <span class="justify-self-start rounded-full px-2 py-1 font-mono text-[11px] font-medium uppercase tracking-wider" :class="STATE[t.state].pill">{{
                                STATE[t.state].label
                            }}</span>
                            <span v-if="t.last_order_at" class="text-[13px] text-muted-foreground">Último pedido {{ since(t.last_order_at, now) }}</span>
                            <div v-if="t.session_id" class="mt-auto flex flex-wrap items-center justify-between gap-2">
                                <b class="tabular-nums">{{ money(t.total_cents) }}</b>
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

                <aside class="grid gap-4 xl:sticky xl:top-4">
                    <section class="grid gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border" aria-labelledby="h-pr">
                        <h2 id="h-pr" class="flex items-center justify-between font-display text-lg font-bold">
                            Prontos a servir
                            <span class="rounded-full px-2 py-1 font-mono text-[11px] tabular-nums" :class="ready.length ? 'bg-qm-success-soft text-qm-success' : 'bg-secondary'">{{
                                ready.length
                            }}</span>
                        </h2>
                        <p v-if="!ready.length" class="text-[13px] text-muted-foreground">Nada à espera de ser servido.</p>
                        <div v-for="o in ready" :key="o.id" class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 border-t border-border pt-3 first-of-type:border-t-0 first-of-type:pt-0">
                            <b>{{ o.table ? `Mesa ${o.table}` : `Nº ${o.number}` }} · {{ o.items.reduce((a, i) => a + i.quantity, 0) }} itens</b>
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
                        Fechar conta liberta a mesa. Enquanto o pagamento pela QMenu não estiver ligado, use-o depois de receber no terminal.
                    </p>
                </aside>
            </div>
        </div>
    </AppLayout>
</template>
