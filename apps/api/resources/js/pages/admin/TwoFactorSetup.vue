<script setup lang="ts">
// Primeira entrada na área de admin: ligar a app de autenticação (Google Authenticator, 1Password, …).
import InputError from '@/components/InputError.vue';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps<{ qr: string; secret: string }>();
const form = useForm({ code: '' });
const submit = () => form.post('/admin/2fa/configurar', { onFinish: () => form.reset('code') });
</script>

<template>
    <AuthBase title="Proteger a área de admin" description="Leia o código com a app de autenticação do telemóvel e escreva os 6 dígitos que aparecem.">
        <Head title="Segundo fator" />
        <div class="grid justify-items-center gap-4">
            <img :src="qr" alt="Código QR para a app de autenticação" class="size-[220px] rounded-md bg-white p-2" />
            <p class="text-center text-xs text-muted-foreground">Sem câmara? Escreva esta chave na app:<br /><code class="select-all break-all font-mono">{{ secret }}</code></p>
        </div>
        <form class="grid gap-3" @submit.prevent="submit">
            <label for="code" class="font-semibold">Código de 6 dígitos</label>
            <input id="code" v-model="form.code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 text-center font-mono text-lg tracking-[0.3em]" />
            <InputError :message="form.errors.code" />
            <button type="submit" class="min-h-11 rounded-md bg-primary font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing || form.code.length < 6">Confirmar</button>
        </form>
    </AuthBase>
</template>
