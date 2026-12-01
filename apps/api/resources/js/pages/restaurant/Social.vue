<script setup lang="ts">
// Redes e avaliações: redes sociais e link do Google Maps (aparecem no topo do menu) e pedido de WhatsApp aos clientes.
import InputError from '@/components/InputError.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

type Social = { instagram: string | null; facebook: string | null; tiktok: string | null; google_maps_url: string | null; whatsapp_optin: boolean };
const props = defineProps<{ social: Social; contacts: number }>();

const form = useForm({
    instagram: props.social.instagram ?? '',
    facebook: props.social.facebook ?? '',
    tiktok: props.social.tiktok ?? '',
    google_maps_url: props.social.google_maps_url ?? '',
    whatsapp_optin: props.social.whatsapp_optin,
});
const save = () => form.put('/redes', { preserveScroll: true });
const networks = [
    ['instagram', 'Instagram'],
    ['facebook', 'Facebook'],
    ['tiktok', 'TikTok'],
] as const;
</script>

<template>
    <Head title="Redes e avaliações" />
    <AppLayout :breadcrumbs="[{ title: 'Redes e avaliações', href: '/redes' }]">
        <form class="flex max-w-3xl flex-col gap-6 p-4 md:p-6" @submit.prevent="save">
            <header class="border-b border-border pb-4">
                <h1 class="font-display text-[26px] font-bold tracking-tight">Redes e avaliações</h1>
                <p class="text-muted-foreground">Aparecem no topo do seu menu. Deixe em branco o que não usa.</p>
            </header>

            <section class="grid gap-4 rounded-xl bg-card p-5 ring-1 ring-inset ring-border sm:grid-cols-3" aria-labelledby="h-redes">
                <h2 id="h-redes" class="text-lg font-bold sm:col-span-3">Redes sociais</h2>
                <div v-for="[key, label] in networks" :key="key" class="grid content-start gap-1.5">
                    <label :for="`rede-${key}`" class="font-semibold">{{ label }}</label>
                    <input
                        :id="`rede-${key}`"
                        v-model="form[key]"
                        type="text"
                        autocomplete="off"
                        placeholder="@utilizador"
                        class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3"
                        :aria-invalid="form.errors[key] ? 'true' : undefined"
                    />
                    <InputError :message="form.errors[key]" />
                </div>
                <p class="text-sm text-muted-foreground sm:col-span-3">Pode escrever o nome de utilizador ou colar o link do perfil.</p>
            </section>

            <section class="grid gap-2 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" aria-labelledby="h-google">
                <h2 id="h-google" class="text-lg font-bold">Avaliações no Google</h2>
                <label for="google" class="font-semibold">Link do restaurante no Google Maps</label>
                <input
                    id="google"
                    v-model="form.google_maps_url"
                    type="url"
                    inputmode="url"
                    placeholder="https://maps.app.goo.gl/…"
                    class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3"
                    :aria-invalid="form.errors.google_maps_url ? 'true' : undefined"
                    aria-describedby="google-ajuda"
                />
                <InputError :message="form.errors.google_maps_url" />
                <p id="google-ajuda" class="text-sm text-muted-foreground">
                    No Google Maps, abra o seu restaurante, carregue em "Partilhar" e cole aqui o link. O menu mostra o botão "Avalie-nos no Google".
                </p>
            </section>

            <section class="flex items-start gap-4 rounded-xl bg-card p-5 ring-1 ring-inset ring-border">
                <input id="whatsapp" v-model="form.whatsapp_optin" type="checkbox" class="mt-1 size-5 flex-none accent-[hsl(var(--primary))]" />
                <div class="grid gap-1">
                    <label for="whatsapp" class="text-lg font-bold">Pedir WhatsApp aos clientes</label>
                    <p class="text-muted-foreground">
                        Quando o cliente lê o QR da mesa, pode deixar o WhatsApp para receber as suas promoções. É sempre opcional e o cliente tem de aceitar.
                    </p>
                    <p class="text-sm">
                        <Link href="/clientes-whatsapp" class="font-semibold underline underline-offset-4">Clientes WhatsApp</Link>
                        <span class="text-muted-foreground"> · {{ contacts === 1 ? '1 contacto' : `${contacts} contactos` }}</span>
                    </p>
                </div>
            </section>

            <div>
                <button type="submit" class="min-h-11 rounded-md bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing">Guardar</button>
            </div>
        </form>
    </AppLayout>
</template>
