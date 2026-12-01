<script setup lang="ts">
// Sem convite não há registo: quem quer a QMenu pede uma apresentação na página pública.
import TextLink from '@/components/TextLink.vue';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{ publicUrl: string; reason: string | null }>();
</script>

<template>
    <AuthBase title="A QMenu funciona por convite" description="Para usar a QMenu, peça uma apresentação. Se fizer sentido para o seu restaurante, enviamos-lhe um convite.">
        <Head title="Criar conta" />

        <p v-if="reason" role="alert" class="rounded-md px-4 py-3 text-sm font-medium text-qm-danger ring-1 ring-inset ring-current">{{ reason }}</p>

        <a
            :href="`${publicUrl}/#pedir`"
            class="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-primary px-4 text-base font-semibold text-primary-foreground hover:opacity-90"
        >
            Pedir apresentação
        </a>

        <p class="rounded-md bg-card px-4 py-3 text-center text-sm ring-1 ring-inset ring-border">
            Já tem conta?
            <TextLink :href="route('login')" class="font-semibold">Entrar</TextLink>
        </p>
    </AuthBase>
</template>
