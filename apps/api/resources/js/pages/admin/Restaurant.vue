<script setup lang="ts">
// Ficha de um restaurante no admin: dados, equipa, mensalidade, faturas e histórico de ações.
// (Os botões das ações chegam na tarefa seguinte.)
import { money } from '@/composables/useLiveOrders';
import AdminLayout from '@/layouts/AdminLayout.vue';

type Person = { id: number; name: string; email: string; role: string; blocked: boolean; blocked_reason: string | null; super_admin: boolean };
type Invoice = { id: number; period: string; status: string; number: string | null; url: string | null; error: string | null; total_cents: number };
type Action = { id: number; label: string; reason: string | null; admin: string | null; created_at: string };
defineProps<{
    restaurant: {
        id: number; name: string; slug: string; site_url: string; address: string | null; phone: string | null; nif: string | null;
        created_at: string; published: boolean; state: string; state_label: string;
        billing: { legal_name: string | null; address: string; trial_ends_at: string | null; paid_until: string | null; exempt: boolean };
        admin: { suspended_reason: string | null; offline_reason: string | null };
        team: Person[]; no_owner_with_access: boolean; invoices: Invoice[]; actions: Action[];
    };
    can: { extend_trial: boolean };
}>();
const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('pt-PT', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const ROLES: Record<string, string> = { owner: 'Dono', manager: 'Gerente', staff: 'Sala', kitchen: 'Cozinha' };
</script>

<template>
    <AdminLayout :title="restaurant.name">
        <header class="grid gap-1">
            <h1 class="font-display text-[26px] font-bold tracking-tight">{{ restaurant.name }}</h1>
            <p class="text-muted-foreground">
                <a :href="restaurant.site_url" target="_blank" rel="noopener" class="font-mono underline">{{ restaurant.slug }}</a> · {{ restaurant.state_label }} ·
                {{ restaurant.published ? 'Publicado' : 'Por publicar' }} · registo a {{ date(restaurant.created_at) }}
            </p>
            <p v-if="restaurant.admin.suspended_reason" class="text-sm text-qm-danger">Suspenso pela QMenu: {{ restaurant.admin.suspended_reason }}</p>
            <p v-if="restaurant.admin.offline_reason" class="text-sm text-qm-danger">Fora do ar pela QMenu: {{ restaurant.admin.offline_reason }}</p>
            <p v-if="restaurant.no_owner_with_access" class="rounded-md bg-qm-accent-soft px-3 py-2 text-sm">Este restaurante não tem dono com acesso.</p>
        </header>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
                <h2 class="font-display text-xl font-bold">Dados</h2>
                <p>NIF {{ restaurant.nif ?? '—' }} · {{ restaurant.phone ?? 'sem telefone' }}</p>
                <p class="text-sm text-muted-foreground">{{ restaurant.address ?? 'Sem morada' }}</p>
                <h3 class="mt-2 font-semibold">Mensalidade</h3>
                <p class="text-sm">{{ restaurant.billing.legal_name ?? 'Sem dados de faturação' }} · {{ restaurant.billing.address || '—' }}</p>
                <p class="text-sm">Grátis até {{ date(restaurant.billing.trial_ends_at) }} · pago até {{ date(restaurant.billing.paid_until) }}</p>
            </section>
            <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
                <h2 class="font-display text-xl font-bold">Equipa</h2>
                <div v-for="p in restaurant.team" :key="p.id" class="flex flex-wrap items-baseline justify-between gap-2 border-t border-border pt-2 first-of-type:border-0 first-of-type:pt-0">
                    <span>{{ p.name }} <small class="text-muted-foreground">{{ p.email }}</small></span>
                    <span class="text-sm">{{ ROLES[p.role] ?? p.role }}<b v-if="p.blocked" class="ml-2 text-qm-danger">Bloqueado</b></span>
                </div>
            </section>
        </div>

        <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
            <h2 class="font-display text-xl font-bold">Faturas da mensalidade</h2>
            <p v-if="!restaurant.invoices.length" class="text-sm text-muted-foreground">Ainda sem faturas.</p>
            <div v-for="i in restaurant.invoices" :key="i.id" class="flex flex-wrap justify-between gap-2 text-sm">
                <span class="first-letter:uppercase">{{ i.period }}</span><span class="tabular-nums">{{ money(i.total_cents) }}</span>
                <span>{{ i.number ?? (i.status === 'failed' ? `Falhou: ${i.error ?? ''}` : 'Em emissão') }}</span>
            </div>
        </section>

        <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
            <h2 class="font-display text-xl font-bold">Histórico de ações</h2>
            <p v-if="!restaurant.actions.length" class="text-sm text-muted-foreground">Nenhuma ação da QMenu.</p>
            <div v-for="a in restaurant.actions" :key="a.id" class="text-sm">
                <b>{{ a.label }}</b> · {{ a.admin }} · {{ new Date(a.created_at).toLocaleString('pt-PT') }}<span v-if="a.reason" class="text-muted-foreground"> · {{ a.reason }}</span>
            </div>
        </section>
    </AdminLayout>
</template>
