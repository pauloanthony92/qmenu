<script setup lang="ts">
// Registo de todas as ações do super admin, das mais recentes para as mais antigas.
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Action = { id: number; label: string; reason: string | null; admin: string | null; restaurant: { id: number; name: string } | null; user: { name: string; email: string } | null; data: { email?: string } | null; created_at: string };
const props = defineProps<{
    actions: { data: Action[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { action: string };
    labels: Record<string, string>;
}>();
const action = ref(props.filters.action);
const filter = () => router.get('/admin/registo', action.value ? { action: action.value } : {}, { preserveState: true });
const when = (iso: string) => new Date(iso).toLocaleString('pt-PT', { dateStyle: 'short', timeStyle: 'short' });
const pageLabel = (l: string) => l.replace('&laquo; Previous', '← Anterior').replace('Next &raquo;', 'Seguinte →');
</script>

<template>
    <AdminLayout title="Registo de ações">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <h1 class="font-display text-[26px] font-bold tracking-tight">Registo de ações</h1>
            <label class="grid gap-1.5 text-sm font-semibold">
                Ação
                <select v-model="action" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 font-normal" @change="filter">
                    <option value="">Todas</option>
                    <option v-for="(label, key) in labels" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
        </header>
        <ol class="grid gap-2">
            <li v-for="a in actions.data" :key="a.id" class="grid gap-1 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span>
                        <b>{{ a.admin ?? 'Admin' }}</b> {{ a.label.toLowerCase() }}
                        <Link v-if="a.restaurant" :href="`/admin/restaurantes/${a.restaurant.id}`" class="font-semibold underline">{{ a.restaurant.name }}</Link>
                        <template v-if="a.user"> · {{ a.user.name }} ({{ a.user.email }})</template>
                        <template v-else-if="a.data?.email"> {{ a.data.email }}</template>
                    </span>
                    <time class="text-sm tabular-nums text-muted-foreground" :datetime="a.created_at">{{ when(a.created_at) }}</time>
                </div>
                <p v-if="a.reason" class="text-sm text-muted-foreground">Motivo: {{ a.reason }}</p>
            </li>
            <li v-if="!actions.data.length" class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">Ainda não há ações registadas.</li>
        </ol>
        <nav v-if="actions.links.length > 3" class="flex flex-wrap gap-1" aria-label="Páginas">
            <component
                :is="l.url ? Link : 'span'"
                v-for="l in actions.links"
                :key="l.label"
                :href="l.url ?? undefined"
                class="rounded-md px-3 py-1.5 text-sm"
                :class="l.active ? 'bg-primary text-primary-foreground' : l.url ? 'ring-1 ring-inset ring-border' : 'text-muted-foreground'"
                v-html="pageLabel(l.label)"
            />
        </nav>
    </AdminLayout>
</template>
