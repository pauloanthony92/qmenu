<script setup lang="ts">
// Cada sessão: código da app de autenticação (ou um código de recuperação) antes de abrir a área de admin.
import InputError from '@/components/InputError.vue';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const recovery = ref(false);
const form = useForm({ code: '' });
const submit = () => form.post('/admin/2fa', { onFinish: () => form.reset('code') });
</script>

<template>
    <AuthBase title="Admin QMenu" :description="recovery ? 'Escreva um dos códigos de recuperação que guardou.' : 'Escreva o código de 6 dígitos da app de autenticação.'">
        <Head title="Código de acesso" />
        <form class="grid gap-3" @submit.prevent="submit">
            <label for="code" class="font-semibold">{{ recovery ? 'Código de recuperação' : 'Código' }}</label>
            <input
                id="code"
                v-model="form.code"
                :inputmode="recovery ? 'text' : 'numeric'"
                autocomplete="one-time-code"
                :maxlength="recovery ? 9 : 6"
                autofocus
                class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 text-center font-mono text-lg tracking-[0.2em]"
            />
            <InputError :message="form.errors.code" />
            <button type="submit" class="min-h-11 rounded-md bg-primary font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing || !form.code">Entrar</button>
            <button type="button" class="text-sm font-semibold text-muted-foreground underline" @click="recovery = !recovery; form.code = ''">
                {{ recovery ? 'Usar o código da app' : 'Não tenho o telemóvel: usar um código de recuperação' }}
            </button>
        </form>
    </AuthBase>
</template>
