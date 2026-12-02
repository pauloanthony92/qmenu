<script setup lang="ts">
import LiveHeader from '@/components/orders/LiveHeader.vue';
import { minutesSince, since, useLiveOrders } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LiveOrder, OrderStatus } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ service: 'mesa' | 'balcao'; orders: LiveOrder[] }>();

const LATE_AFTER_MIN = 15;
const { now } = useLiveOrders(() => (highlight.value = true));
const highlight = ref(false);
watch(highlight, (v) => v && setTimeout(() => (highlight.value = false), 4000));

const big = ref(false);
try {
    big.value = localStorage.getItem('qm-k-big') === '1';
} catch {
    /* sem armazenamento: começa com letra normal */
}
watch(big, (v) => {
    try {
        localStorage.setItem('qm-k-big', v ? '1' : '0');
    } catch {
        /* ignorar */
    }
});

const columns = computed(() => [
    { key: 'received' as const, title: 'Novos', orders: props.orders.filter((o) => o.status === 'received') },
    { key: 'preparing' as const, title: 'Em preparação', orders: props.orders.filter((o) => o.status === 'preparing') },
    { key: 'ready' as const, title: 'Prontos', orders: props.orders.filter((o) => o.status === 'ready') },
]);

const busy = ref<string | null>(null);
function move(order: LiveOrder, status: OrderStatus) {
    busy.value = order.id;
    router.post(`/pedidos/${order.id}/estado`, { status }, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
const isLate = (o: LiveOrder) => o.status !== 'ready' && minutesSince(o.placed_at, now.value) >= LATE_AFTER_MIN;
const who = (o: LiveOrder) => (o.pickup ? `Levantar ${o.pickup.time}` : o.table ? `Mesa ${o.table}` : `Nº ${o.number}`);
</script>

<template>
    <Head title="Cozinha" />
    <AppLayout :breadcrumbs="[{ title: 'Pedidos ao vivo', href: '/pedidos/sala' }, { title: 'Cozinha', href: '/pedidos/cozinha' }]">
        <div class="flex flex-col gap-5 p-4 md:p-6" :class="big && 'k-big'">
            <LiveHeader current="cozinha">
                <label class="flex items-center gap-2 text-sm" for="k-big">
                    <input id="k-big" v-model="big" type="checkbox" class="size-4 accent-[hsl(var(--primary))]" />
                    Letra grande
                </label>
            </LiveHeader>

            <div class="grid items-start gap-4 lg:grid-cols-3">
                <section v-for="col in columns" :key="col.key" class="grid min-w-0 content-start gap-3" :aria-labelledby="`k-${col.key}`">
                    <header class="flex items-center justify-between px-1">
                        <h2 :id="`k-${col.key}`" class="font-display text-xl font-bold">{{ col.title }}</h2>
                        <span
                            class="rounded-full px-2 py-1 font-mono text-[11px] font-medium uppercase tracking-wider tabular-nums"
                            :class="col.key === 'received' && col.orders.length ? 'bg-qm-accent-soft text-qm-accent-text' : 'bg-secondary'"
                            >{{ col.orders.length }}</span
                        >
                    </header>

                    <div v-if="!col.orders.length" class="rounded-xl border-[1.5px] border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                        {{ col.key === 'received' ? 'Sem pedidos novos. Os pedidos aparecem aqui assim que são enviados.' : 'Vazio.' }}
                    </div>

                    <article
                        v-for="o in col.orders"
                        :key="o.id"
                        class="grid gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border transition-shadow"
                        :class="[isLate(o) && 'ring-2 ring-qm-danger', highlight && col.key === 'received' && 'shadow-[0_0_0_3px_var(--qm-accent)]']"
                        :aria-label="`${who(o)}, pedido ${o.number}`"
                    >
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="ticket-who font-display text-[26px] font-bold leading-none">{{ who(o) }}</span>
                            <span class="font-mono text-[13px]" :class="isLate(o) ? 'font-semibold text-qm-danger' : 'text-muted-foreground'">
                                #{{ o.number }} · {{ since(o.placed_at, now) }}<template v-if="isLate(o)"> · atrasado</template>
                            </span>
                        </div>
                        <ul class="grid gap-2">
                            <li v-for="(it, i) in o.items" :key="i" class="ticket-line grid grid-cols-[34px_1fr] gap-2 text-[17px] leading-snug">
                                <span class="font-mono font-bold">{{ it.quantity }}×</span>
                                <span>
                                    {{ it.name }}
                                    <span v-if="it.options.length" class="block text-sm text-muted-foreground">{{ it.options.join(' · ') }}</span>
                                    <span v-if="it.note" class="mt-1 inline-block rounded-md bg-qm-accent-soft px-2 py-0.5 text-sm font-semibold text-qm-accent-text">{{ it.note }}</span>
                                </span>
                            </li>
                        </ul>
                        <button
                            v-if="o.status === 'received'"
                            type="button"
                            class="min-h-[52px] w-full rounded-lg bg-qm-accent px-4 text-base font-semibold text-qm-on-accent disabled:opacity-60"
                            :disabled="busy === o.id"
                            @click="move(o, 'preparing')"
                        >
                            Começar
                        </button>
                        <button
                            v-else-if="o.status === 'preparing'"
                            type="button"
                            class="min-h-[52px] w-full rounded-lg bg-primary px-4 text-base font-semibold text-primary-foreground disabled:opacity-60"
                            :disabled="busy === o.id"
                            @click="move(o, 'ready')"
                        >
                            Pronto
                        </button>
                        <button
                            v-else-if="service === 'balcao'"
                            type="button"
                            class="min-h-[52px] w-full rounded-lg bg-card px-4 text-base font-semibold ring-[1.5px] ring-inset ring-border disabled:opacity-60"
                            :disabled="busy === o.id"
                            @click="move(o, 'served')"
                        >
                            Entregue ao cliente
                        </button>
                        <span v-else class="justify-self-start rounded-full bg-qm-success-soft px-2 py-1 font-mono text-[11px] font-medium uppercase tracking-wider text-qm-success"
                            >À espera da sala</span
                        >
                    </article>
                </section>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.k-big .ticket-line {
    font-size: 21px;
}
.k-big .ticket-who {
    font-size: 32px;
}
</style>
