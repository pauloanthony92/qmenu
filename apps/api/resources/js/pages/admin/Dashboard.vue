<script setup lang="ts">
// Resumo do negócio: quantos restaurantes há, em que estado e quanto entra por mês.
import { money } from '@/composables/useLiveOrders';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    dashboard: { total: number; by_state: Record<string, number>; labels: Record<string, string>; new_this_week: number; published: number; unpublished: number; mrr_cents: number; new_demo_requests: number };
}>();
const page = usePage<SharedData>();
const codes = computed(() => page.props.flash?.recovery_codes ?? null);
const ORDER = ['trial', 'active', 'past_due', 'suspended', 'offline', 'admin_suspended', 'admin_offline', 'exempt'];
const ALERT = ['past_due', 'suspended', 'offline', 'admin_suspended', 'admin_offline'];
const states = computed(() => ORDER.map((s) => ({ key: s, label: props.dashboard.labels[s], n: props.dashboard.by_state[s] ?? 0 })));
</script>

<template>
    <AdminLayout title="Resumo">
        <section v-if="codes" class="grid gap-2 rounded-xl bg-qm-accent-soft p-5" role="status">
            <b>Guarde estes códigos de recuperação num sítio seguro.</b>
            <p class="text-sm">Cada um serve uma vez, se perder o telemóvel. Não voltam a ser mostrados.</p>
            <ul class="grid grid-cols-2 gap-1 font-mono sm:grid-cols-4">
                <li v-for="c in codes" :key="c" class="select-all">{{ c }}</li>
            </ul>
        </section>

        <h1 class="font-display text-[26px] font-bold tracking-tight">Resumo</h1>

        <Link
            v-if="dashboard.new_demo_requests"
            href="/admin/pedidos?estado=novo"
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-qm-accent-soft p-4 font-semibold text-qm-accent-text"
        >
            <span>{{ dashboard.new_demo_requests === 1 ? '1 pedido de apresentação novo' : `${dashboard.new_demo_requests} pedidos de apresentação novos` }}</span>
            <span class="underline underline-offset-4">Ver pedidos</span>
        </Link>

        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Números principais">
            <div class="grid gap-1 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                <span class="text-sm text-muted-foreground">Restaurantes</span><b class="font-display text-3xl tabular-nums">{{ dashboard.total }}</b>
            </div>
            <div class="grid gap-1 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                <span class="text-sm text-muted-foreground">Receita mensal (sem IVA)</span><b class="font-display text-3xl tabular-nums">{{ money(dashboard.mrr_cents) }}</b>
            </div>
            <div class="grid gap-1 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                <span class="text-sm text-muted-foreground">Novos nos últimos 7 dias</span><b class="font-display text-3xl tabular-nums">{{ dashboard.new_this_week }}</b>
            </div>
            <div class="grid gap-1 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                <span class="text-sm text-muted-foreground">Publicados</span>
                <b class="font-display text-3xl tabular-nums">{{ dashboard.published }}</b>
                <small class="text-muted-foreground">{{ dashboard.unpublished }} por publicar</small>
            </div>
        </section>

        <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" aria-labelledby="h-estados">
            <h2 id="h-estados" class="font-display text-xl font-bold">Por estado da mensalidade</h2>
            <Link
                v-for="s in states"
                :key="s.key"
                :href="`/admin/restaurantes?state=${s.key}`"
                class="flex items-center justify-between rounded-md px-3 py-2 hover:bg-secondary"
            >
                <span :class="ALERT.includes(s.key) && s.n ? 'font-semibold text-qm-danger' : ''">{{ s.label }}</span>
                <b class="tabular-nums">{{ s.n }}</b>
            </Link>
            <p class="text-xs text-muted-foreground">Receita = restaurantes ativos e com pagamento em falta × 29,99 €. Indicativa: o valor exato está no Stripe.</p>
        </section>
    </AdminLayout>
</template>
