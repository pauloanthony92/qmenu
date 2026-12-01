<script setup lang="ts">
// Lista de restaurantes com pesquisa e filtros (feitos no servidor).
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Row = { id: number; name: string; slug: string; owner: { name: string; email: string } | null; created_at: string; published: boolean; state: string; state_label: string };
const props = defineProps<{
    restaurants: { data: Row[]; links: { url: string | null; label: string; active: boolean }[]; total: number; per_page: number };
    filters: { q: string; state: string; published: string };
    labels: Record<string, string>;
}>();

const form = reactive({ ...props.filters });
const search = () => router.get('/admin/restaurantes', Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true });
const date = (iso: string) => new Date(iso).toLocaleDateString('pt-PT', { day: 'numeric', month: 'short', year: 'numeric' });
const ALERT = ['past_due', 'suspended', 'offline', 'admin_suspended', 'admin_offline'];
const pageLabel = (l: string) => l.replace('&laquo; Previous', '← Anterior').replace('Next &raquo;', 'Seguinte →');
</script>

<template>
    <AdminLayout title="Restaurantes">
        <header class="flex flex-wrap items-baseline justify-between gap-3">
            <h1 class="font-display text-[26px] font-bold tracking-tight">Restaurantes</h1>
            <span class="text-muted-foreground">{{ restaurants.total }} encontrados</span>
        </header>

        <form class="flex flex-wrap items-end gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border" role="search" @submit.prevent="search">
            <div class="grid min-w-[220px] flex-1 gap-1.5">
                <label for="q" class="text-sm font-semibold">Pesquisar</label>
                <input id="q" v-model="form.q" placeholder="Nome, endereço ou NIF" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
            </div>
            <div class="grid gap-1.5">
                <label for="estado" class="text-sm font-semibold">Estado</label>
                <select id="estado" v-model="form.state" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" @change="search">
                    <option value="">Todos</option>
                    <option v-for="(label, key) in labels" :key="key" :value="key">{{ label }}</option>
                </select>
            </div>
            <div class="grid gap-1.5">
                <label for="publicado" class="text-sm font-semibold">Site</label>
                <select id="publicado" v-model="form.published" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" @change="search">
                    <option value="">Todos</option>
                    <option value="1">Publicado</option>
                    <option value="0">Por publicar</option>
                </select>
            </div>
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground">Pesquisar</button>
        </form>

        <div class="overflow-x-auto rounded-xl bg-card ring-1 ring-inset ring-border">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-border text-xs uppercase tracking-wider text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Restaurante</th>
                        <th class="px-4 py-3 font-medium">Dono</th>
                        <th class="px-4 py-3 font-medium">Registo</th>
                        <th class="px-4 py-3 font-medium">Site</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in restaurants.data" :key="r.id" class="border-b border-border last:border-0 hover:bg-secondary/50">
                        <td class="px-4 py-3">
                            <Link :href="`/admin/restaurantes/${r.id}`" class="font-semibold underline-offset-2 hover:underline">{{ r.name }}</Link>
                            <div class="font-mono text-xs text-muted-foreground">{{ r.slug }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <template v-if="r.owner">{{ r.owner.name }}<div class="text-xs text-muted-foreground">{{ r.owner.email }}</div></template>
                            <span v-else class="text-muted-foreground">Sem dono</span>
                        </td>
                        <td class="px-4 py-3 tabular-nums">{{ date(r.created_at) }}</td>
                        <td class="px-4 py-3">{{ r.published ? 'Publicado' : 'Por publicar' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-1 font-mono text-[11px] uppercase tracking-wider" :class="ALERT.includes(r.state) ? 'bg-qm-danger-soft text-qm-danger' : 'bg-secondary'">{{
                                r.state_label
                            }}</span>
                        </td>
                    </tr>
                    <tr v-if="!restaurants.data.length">
                        <td colspan="5" class="px-4 py-8 text-center text-muted-foreground">Nenhum restaurante com estes filtros.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="restaurants.links.length > 3" class="flex flex-wrap gap-1" aria-label="Páginas">
            <component
                :is="l.url ? Link : 'span'"
                v-for="l in restaurants.links"
                :key="l.label"
                :href="l.url ?? undefined"
                preserve-scroll
                class="rounded-md px-3 py-1.5 text-sm"
                :class="l.active ? 'bg-primary text-primary-foreground' : l.url ? 'ring-1 ring-inset ring-border' : 'text-muted-foreground'"
                v-html="pageLabel(l.label)"
            />
        </nav>
    </AdminLayout>
</template>
