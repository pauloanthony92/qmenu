<script setup lang="ts">
// Convites para criar conta. Só quem tem convite consegue registar-se.
import AdminAction from '@/components/admin/AdminAction.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { useForm } from '@inertiajs/vue3';

type Inv = { id: number; email: string; state: string; expires_at: string; accepted_at: string | null; inviter: string | null; from_request: boolean; created_at: string };
defineProps<{ invitations: Inv[]; validDays: number }>();

const form = useForm({ email: '' });
const send = () => form.post('/admin/convites', { preserveScroll: true, onSuccess: () => form.reset() });
const day = (iso: string) => new Date(iso).toLocaleDateString('pt-PT', { dateStyle: 'medium' });
const tone: Record<string, string> = {
    pendente: 'bg-qm-accent-soft text-qm-accent-text',
    aceite: 'bg-qm-success-soft text-qm-success',
    expirado: 'bg-muted text-muted-foreground',
    cancelado: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <AdminLayout title="Convites">
        <header class="grid gap-1">
            <h1 class="font-display text-[26px] font-bold tracking-tight">Convites</h1>
            <p class="text-muted-foreground">Cada convite é um link para criar conta, só para aquele email, válido durante {{ validDays }} dias.</p>
        </header>

        <form class="flex flex-wrap items-end gap-3 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="send">
            <div class="grid min-w-[240px] flex-1 gap-1.5">
                <label for="convite-email" class="font-semibold">Convidar por email</label>
                <input id="convite-email" v-model="form.email" type="email" required placeholder="email@restaurante.pt" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                <p v-if="form.errors.email" class="text-sm font-medium text-qm-danger">{{ form.errors.email }}</p>
            </div>
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing || !form.email">
                Enviar convite
            </button>
        </form>

        <ol class="grid gap-2">
            <li v-for="i in invitations" :key="i.id" class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                <div class="grid gap-0.5">
                    <span class="flex flex-wrap items-center gap-2">
                        <b>{{ i.email }}</b>
                        <span class="rounded-full px-2 py-0.5 text-xs font-bold uppercase tracking-wider" :class="tone[i.state]">{{ i.state }}</span>
                    </span>
                    <small class="text-muted-foreground">
                        Enviado a {{ day(i.created_at) }}<template v-if="i.inviter"> por {{ i.inviter }}</template><template v-if="i.from_request"> · a partir de um pedido</template> ·
                        <template v-if="i.accepted_at">conta criada a {{ day(i.accepted_at) }}</template><template v-else>válido até {{ day(i.expires_at) }}</template>
                    </small>
                </div>
                <div v-if="i.state !== 'aceite'" class="flex flex-wrap gap-2">
                    <AdminAction :url="`/admin/convites/${i.id}/reenviar`" label="Reenviar" :confirm="`Enviar um link novo para ${i.email}? O link anterior deixa de funcionar.`" />
                    <AdminAction
                        v-if="i.state === 'pendente'"
                        :url="`/admin/convites/${i.id}/cancelar`"
                        label="Cancelar"
                        :confirm="`Cancelar o convite de ${i.email}? O link deixa de funcionar.`"
                        danger
                    />
                </div>
            </li>
            <li v-if="!invitations.length" class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">Ainda não enviou convites.</li>
        </ol>
    </AdminLayout>
</template>
