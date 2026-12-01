<script setup lang="ts">
// Pedidos de apresentação feitos em qmenu.pt: contactar, convidar ou recusar.
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Link, router, useForm } from '@inertiajs/vue3';

type Req = {
    id: number;
    name: string;
    restaurant: string;
    email: string;
    phone: string;
    city: string;
    tables: string;
    message: string | null;
    status: string;
    invitation: string | null;
    created_at: string;
};
defineProps<{ requests: Req[]; counts: Record<string, number>; statuses: Record<string, string>; filter: string | null }>();

const when = (iso: string) => new Date(iso).toLocaleString('pt-PT', { dateStyle: 'short', timeStyle: 'short' });
const setStatus = (r: Req, status: string) => router.post(`/admin/pedidos/${r.id}/estado`, { status }, { preserveScroll: true });
const invite = useForm({});
const sendInvite = (r: Req) => {
    if (confirm(`Enviar um convite para ${r.email}? A pessoa recebe um link para criar conta, válido durante 14 dias.`)) {
        invite.post(`/admin/pedidos/${r.id}/convidar`, { preserveScroll: true });
    }
};
const onStatus = (r: Req, e: Event) => setStatus(r, (e.target as HTMLSelectElement).value);
const tone: Record<string, string> = {
    novo: 'bg-qm-accent-soft text-qm-accent-text',
    contactado: 'bg-secondary',
    convidado: 'bg-qm-success-soft text-qm-success',
    recusado: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <AdminLayout title="Pedidos de apresentação">
        <header class="grid gap-1">
            <h1 class="font-display text-[26px] font-bold tracking-tight">Pedidos de apresentação</h1>
            <p class="text-muted-foreground">Chegam do formulário em qmenu.pt. Depois da apresentação, envie o convite para a pessoa criar conta.</p>
        </header>

        <nav class="flex flex-wrap gap-2" aria-label="Filtrar por estado">
            <Link
                href="/admin/pedidos"
                class="rounded-full px-3 py-1.5 text-sm font-semibold ring-1 ring-inset ring-border"
                :class="!filter && 'bg-primary text-primary-foreground ring-primary'"
                :aria-current="!filter ? 'page' : undefined"
                >Todos</Link
            >
            <Link
                v-for="(label, key) in statuses"
                :key="key"
                :href="`/admin/pedidos?estado=${key}`"
                class="rounded-full px-3 py-1.5 text-sm font-semibold ring-1 ring-inset ring-border"
                :class="filter === key && 'bg-primary text-primary-foreground ring-primary'"
                :aria-current="filter === key ? 'page' : undefined"
                >{{ label }} ({{ counts[key] ?? 0 }})</Link
            >
        </nav>

        <ol class="grid gap-3">
            <li v-for="r in requests" :key="r.id" class="grid gap-3 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="grid gap-0.5">
                        <h2 class="text-lg font-bold">{{ r.restaurant }} <span class="font-normal text-muted-foreground">· {{ r.city }}</span></h2>
                        <p>{{ r.name }} · {{ r.tables }} mesas</p>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-xs font-bold uppercase tracking-wider" :class="tone[r.status]">{{ statuses[r.status] }}</span>
                </div>
                <p class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                    <a :href="`mailto:${r.email}`" class="font-semibold underline underline-offset-4">{{ r.email }}</a>
                    <a :href="`tel:${r.phone.replace(/\s/g, '')}`" class="font-semibold underline underline-offset-4">{{ r.phone }}</a>
                    <time class="text-muted-foreground" :datetime="r.created_at">Pedido a {{ when(r.created_at) }}</time>
                </p>
                <p v-if="r.message" class="whitespace-pre-line rounded-md bg-background p-3 text-sm">{{ r.message }}</p>
                <div class="flex flex-wrap items-end gap-3 border-t border-border pt-3">
                    <label class="grid gap-1 text-sm font-semibold">
                        Estado
                        <select :value="r.status" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 font-normal" @change="onStatus(r, $event)">
                            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
                        </select>
                    </label>
                    <button
                        type="button"
                        class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60"
                        :disabled="invite.processing || r.invitation === 'aceite'"
                        @click="sendInvite(r)"
                    >
                        {{ r.invitation === 'pendente' ? 'Reenviar convite' : 'Convidar' }}
                    </button>
                    <span v-if="r.invitation" class="pb-3 text-sm text-muted-foreground">Convite {{ r.invitation }}</span>
                </div>
            </li>
            <li v-if="!requests.length" class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">
                Ainda não há pedidos{{ filter ? ' neste estado' : '' }}.
            </li>
        </ol>
    </AdminLayout>
</template>
