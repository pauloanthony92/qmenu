<script setup lang="ts">
// Clientes que aceitaram receber promoções por WhatsApp. O restaurante exporta e envia pelo WhatsApp Business.
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';

type Contact = { id: number; phone: string; consented_at: string; table: string | null; unsubscribed: boolean };
defineProps<{ contacts: Contact[]; counts: { active: number; unsubscribed: number }; optin: boolean }>();

const when = (iso: string) => new Date(iso).toLocaleString('pt-PT', { dateStyle: 'medium', timeStyle: 'short' });
const pretty = (p: string) => (p.startsWith('+351') && p.length === 13 ? `+351 ${p.slice(4, 7)} ${p.slice(7, 10)} ${p.slice(10)}` : p);
function unsubscribe(c: Contact) {
    if (confirm(`${pretty(c.phone)} deixa de receber promoções. Continuar?`)) router.post(`/clientes-whatsapp/${c.id}/cancelou`, {}, { preserveScroll: true });
}
function remove(c: Contact) {
    if (confirm(`Apagar ${pretty(c.phone)} da lista? Não pode ser desfeito.`)) router.delete(`/clientes-whatsapp/${c.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Clientes WhatsApp" />
    <AppLayout :breadcrumbs="[{ title: 'Clientes WhatsApp', href: '/clientes-whatsapp' }]">
        <div class="flex flex-col gap-5 p-4 md:p-6">
            <header class="flex flex-wrap items-end justify-between gap-4 border-b border-border pb-4">
                <div>
                    <h1 class="font-display text-[26px] font-bold tracking-tight">Clientes WhatsApp</h1>
                    <p class="text-muted-foreground">
                        {{ counts.active === 1 ? '1 cliente aceitou' : `${counts.active} clientes aceitaram` }} receber promoções<template v-if="counts.unsubscribed">
                            · {{ counts.unsubscribed }} cancelaram</template
                        >
                    </p>
                </div>
                <a
                    v-if="counts.active"
                    href="/clientes-whatsapp/exportar"
                    class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 font-semibold text-primary-foreground"
                    >Exportar CSV</a
                >
            </header>

            <p v-if="!optin" class="rounded-md bg-qm-accent-soft px-4 py-3 text-qm-accent-text">
                O pedido de WhatsApp está desligado. Ligue-o em <Link href="/redes" class="font-semibold underline underline-offset-4">Redes e avaliações</Link>.
            </p>
            <p class="rounded-md bg-card px-4 py-3 text-sm ring-1 ring-inset ring-border">
                Envie as promoções pelo WhatsApp Business, por exemplo com uma lista de difusão. Se alguém pedir para sair, marque como "cancelou".
            </p>

            <div v-if="contacts.length" class="overflow-x-auto rounded-xl bg-card ring-1 ring-inset ring-border">
                <table class="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr class="text-left text-muted-foreground">
                            <th scope="col" class="px-4 py-3 font-semibold">Número</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Aceitou a</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Mesa</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
                            <th scope="col" class="px-4 py-3"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in contacts" :key="c.id" class="border-t border-border" :class="c.unsubscribed && 'text-muted-foreground'">
                            <td class="px-4 py-3 tabular-nums">{{ pretty(c.phone) }}</td>
                            <td class="px-4 py-3">{{ when(c.consented_at) }}</td>
                            <td class="px-4 py-3">{{ c.table ?? '—' }}</td>
                            <td class="px-4 py-3">{{ c.unsubscribed ? 'Cancelou' : 'Ativo' }}</td>
                            <td class="px-4 py-3 text-right">
                                <button v-if="!c.unsubscribed" type="button" class="min-h-11 font-semibold underline underline-offset-4" @click="unsubscribe(c)">Marcar como cancelou</button>
                                <button v-else type="button" class="min-h-11 font-semibold text-qm-danger underline underline-offset-4" @click="remove(c)">Apagar</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">
                Ainda ninguém deixou o WhatsApp. Os contactos aparecem aqui quando os clientes aceitarem ao ler o QR da mesa.
            </p>
        </div>
    </AppLayout>
</template>
