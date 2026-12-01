<script setup lang="ts">
// Equipa QMenu: quem tem acesso ao admin.
import AdminAction from '@/components/admin/AdminAction.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { useForm } from '@inertiajs/vue3';

defineProps<{ admins: { id: number; name: string; email: string; is_me: boolean; blocked: boolean }[] }>();
const form = useForm({ email: '' });
const grant = () => form.post('/admin/equipa', { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <AdminLayout title="Equipa QMenu">
        <header class="grid gap-1">
            <h1 class="font-display text-[26px] font-bold tracking-tight">Equipa QMenu</h1>
            <p class="text-muted-foreground">Pessoas com acesso ao admin. Podem ver e gerir todos os restaurantes.</p>
        </header>

        <form class="flex flex-wrap items-end gap-3 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="grant">
            <div class="grid min-w-[240px] flex-1 gap-1.5">
                <label for="novo-admin" class="font-semibold">Dar acesso ao admin</label>
                <input id="novo-admin" v-model="form.email" type="email" required placeholder="email@exemplo.pt" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                <p v-if="form.errors.email" class="text-sm font-medium text-qm-danger">{{ form.errors.email }}</p>
                <p v-else class="text-sm text-muted-foreground">A pessoa tem de ter conta na QMenu (criada em "Criar conta").</p>
            </div>
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing || !form.email">Dar acesso</button>
        </form>

        <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" aria-labelledby="h-admins">
            <h2 id="h-admins" class="font-display text-xl font-bold">Com acesso ({{ admins.length }})</h2>
            <div v-for="a in admins" :key="a.id" class="flex flex-wrap items-center justify-between gap-3 border-t border-border py-3 first-of-type:border-t-0">
                <span>
                    <b>{{ a.name }}</b> <small class="text-muted-foreground">{{ a.email }}</small>
                    <span v-if="a.is_me" class="ml-2 rounded-full bg-secondary px-2 py-0.5 font-mono text-[11px] uppercase tracking-wider">Você</span>
                    <span v-if="a.blocked" class="ml-2 text-sm font-semibold text-qm-danger">Bloqueado</span>
                </span>
                <AdminAction
                    v-if="!a.is_me"
                    :url="`/admin/equipa/${a.id}/remover`"
                    label="Retirar acesso"
                    :confirm="`Retirar o acesso ao admin a ${a.name}? A conta continua a existir.`"
                    danger
                />
            </div>
        </section>
    </AdminLayout>
</template>
