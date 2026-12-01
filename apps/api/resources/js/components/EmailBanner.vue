<script setup lang="ts">
// Aviso no topo do painel até o dono confirmar o email (é preciso para publicar o menu).
import type { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage<SharedData>();
const show = computed(() => page.props.auth?.user && page.props.auth.email_verified === false);
const sent = ref(false);
const sending = ref(false);

const resend = () =>
    router.post('/email/verification-notification', {}, {
        preserveScroll: true,
        onStart: () => (sending.value = true),
        onFinish: () => (sending.value = false),
        onSuccess: () => (sent.value = true),
    });
</script>

<template>
    <div v-if="show" role="status" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-border bg-qm-accent-soft px-4 py-2.5 text-sm md:px-6">
        <span class="flex-1">
            <b>Confirme o seu email.</b> Enviámos uma ligação para <b>{{ page.props.auth.user.email }}</b>. É preciso para publicar o menu.
        </span>
        <span v-if="sent" class="font-semibold">Enviado de novo. Veja também o spam.</span>
        <button v-else type="button" class="font-semibold underline disabled:opacity-60" :disabled="sending" @click="resend">Enviar de novo</button>
    </div>
</template>
