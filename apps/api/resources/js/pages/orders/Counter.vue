<script setup lang="ts">
// Balcão: confirma cada pedido antes de a cozinha o receber (Sala → Balcão → Cozinha).
import LiveHeader from '@/components/orders/LiveHeader.vue';
import { money, minutesSince, since, useLiveOrders } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LiveOrder, SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineProps<{ enabled: boolean; pending: LiveOrder[] }>();

const page = usePage<SharedData>();
const { now } = useLiveOrders();
const role = computed(() => page.props.restaurant?.role);
const canSwitch = computed(() => role.value === 'owner' || role.value === 'manager');
const canConfirm = computed(() => role.value !== 'kitchen');

const busy = ref<string | null>(null);
const refusing = ref<string | null>(null);
const reason = ref('');
const REASONS = ['Prato esgotado', 'A cozinha já fechou', 'Pedido repetido', 'Peça ao empregado'];

function accept(o: LiveOrder) {
    busy.value = o.id;
    router.post(`/pedidos/${o.id}/aceitar`, {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
function startRefuse(o: LiveOrder) {
    refusing.value = o.id;
    reason.value = '';
}
function refuse(o: LiveOrder) {
    if (!reason.value.trim()) return;
    busy.value = o.id;
    router.post(
        `/pedidos/${o.id}/recusar`,
        { reason: reason.value },
        {
            preserveScroll: true,
            onFinish: () => (busy.value = null),
            onSuccess: () => (refusing.value = null),
        },
    );
}
function toggle(enabled: boolean) {
    router.post('/pedidos/balcao/confirmar', { enabled }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Balcão" />
    <AppLayout :breadcrumbs="[{ title: 'Pedidos ao vivo', href: '/pedidos/sala' }, { title: 'Balcão', href: '/pedidos/balcao' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <LiveHeader current="balcao" />

            <section class="flex flex-wrap items-start justify-between gap-4 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
                <div class="grid max-w-2xl gap-1">
                    <h2 class="text-lg font-bold">Confirmar os pedidos no balcão</h2>
                    <p class="text-muted-foreground">
                        Com esta opção ligada, cada pedido feito à mesa chega primeiro aqui. Só vai para a cozinha depois de o aceitar.
                    </p>
                </div>
                <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 font-semibold" :class="!canSwitch && 'cursor-not-allowed opacity-60'">
                    <input type="checkbox" class="size-5 accent-[hsl(var(--primary))]" :checked="enabled" :disabled="!canSwitch" @change="toggle(($event.target as HTMLInputElement).checked)" />
                    {{ enabled ? 'Ligado' : 'Desligado' }}
                </label>
            </section>

            <p v-if="!enabled" class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">
                Os pedidos vão direto para a cozinha. Ligue a opção para os confirmar aqui primeiro.
            </p>
            <p v-else-if="!pending.length" class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">
                Não há pedidos por confirmar. Os novos aparecem aqui e toca o sino.
            </p>

            <ol v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3" aria-label="Pedidos por confirmar">
                <li
                    v-for="o in pending"
                    :key="o.id"
                    class="grid content-start gap-3 rounded-xl bg-card p-4 ring-inset"
                    :class="minutesSince(o.placed_at, now) >= 2 ? 'ring-2 ring-qm-accent' : 'ring-1 ring-border'"
                >
                    <header class="flex items-baseline justify-between gap-3">
                        <b class="font-display text-[26px] leading-none">{{ o.pickup ? `Encomenda ${o.pickup.time}` : o.table ? `Mesa ${o.table}` : `#${o.number}` }}</b>
                        <span class="text-sm" :class="minutesSince(o.placed_at, now) >= 2 ? 'font-semibold text-qm-accent-text' : 'text-muted-foreground'">
                            #{{ o.number }} · {{ since(o.placed_at, now) }}
                        </span>
                    </header>
                    <ul class="grid gap-1.5">
                        <li v-for="(i, k) in o.items" :key="k" class="grid">
                            <span><b class="tabular-nums">{{ i.quantity }}×</b> {{ i.name }}</span>
                            <span v-if="i.options.length" class="text-sm text-muted-foreground">{{ i.options.join(' · ') }}</span>
                            <span v-if="i.note" class="text-sm font-medium text-qm-accent-text">“{{ i.note }}”</span>
                        </li>
                    </ul>
                    <p class="flex justify-between border-t border-border pt-2 font-semibold"><span>Total</span><span class="tabular-nums">{{ money(o.total_cents) }}</span></p>

                    <template v-if="canConfirm">
                        <div v-if="refusing !== o.id" class="grid grid-cols-[1fr_auto] gap-2">
                            <button type="button" class="min-h-12 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="busy === o.id" @click="accept(o)">
                                Aceitar
                            </button>
                            <button type="button" class="min-h-12 rounded-md px-4 font-semibold text-qm-danger ring-[1.5px] ring-inset ring-qm-danger" @click="startRefuse(o)">Recusar</button>
                        </div>
                        <form v-else class="grid gap-2" @submit.prevent="refuse(o)">
                            <label :for="`motivo-${o.id}`" class="text-sm font-semibold">Motivo (o cliente vê esta mensagem)</label>
                            <div class="flex flex-wrap gap-1.5">
                                <button v-for="r in REASONS" :key="r" type="button" class="rounded-full px-3 py-1.5 text-sm ring-1 ring-inset ring-border hover:bg-secondary" @click="reason = r">{{ r }}</button>
                            </div>
                            <input :id="`motivo-${o.id}`" v-model="reason" maxlength="200" required class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                            <div class="grid grid-cols-2 gap-2">
                                <button type="submit" class="min-h-11 rounded-md bg-qm-danger px-4 font-semibold text-white disabled:opacity-60" :disabled="!reason.trim() || busy === o.id">Recusar pedido</button>
                                <button type="button" class="min-h-11 rounded-md font-semibold ring-1 ring-inset ring-border" @click="refusing = null">Voltar</button>
                            </div>
                        </form>
                    </template>
                </li>
            </ol>
        </div>
    </AppLayout>
</template>
