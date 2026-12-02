<script setup lang="ts">
// Definições · Palavra-passe: a atual e a nova (uma só vez, com "Mostrar").
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const form = useForm({ current_password: '', password: '' });
const longEnough = computed(() => form.password.length >= 8);
const updatePassword = () =>
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: (errors) => {
            if (errors.password) form.reset('password');
            if (errors.current_password) form.reset('current_password');
        },
    });
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: 'Definições', href: '/settings/profile' }, { title: 'Palavra-passe', href: '/settings/password' }]">
        <Head title="Palavra-passe" />

        <SettingsLayout>
            <form class="grid gap-5 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="updatePassword">
                <header class="grid gap-1">
                    <h2 class="text-lg font-bold">Palavra-passe</h2>
                    <p class="text-sm text-muted-foreground">Use uma palavra-passe longa, que não use noutros sites.</p>
                </header>

                <div class="grid gap-1.5">
                    <label for="current_password" class="font-semibold">Palavra-passe atual</label>
                    <PasswordInput id="current_password" v-model="form.current_password" autocomplete="current-password" />
                    <InputError :message="form.errors.current_password" />
                </div>

                <div class="grid gap-1.5">
                    <label for="password" class="font-semibold">Palavra-passe nova</label>
                    <PasswordInput id="password" v-model="form.password" autocomplete="new-password" describedby="nova-ajuda" />
                    <p id="nova-ajuda" class="text-sm" :class="longEnough ? 'text-qm-success' : 'text-muted-foreground'">
                        {{ longEnough ? '✓ Pelo menos 8 caracteres' : 'Pelo menos 8 caracteres' }}
                    </p>
                    <InputError :message="form.errors.password" />
                </div>

                <div class="flex items-center gap-4">
                    <button type="submit" class="min-h-11 rounded-md bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing">
                        Mudar palavra-passe
                    </button>
                    <p v-if="form.recentlySuccessful" role="status" class="text-sm font-medium text-qm-success">Palavra-passe mudada.</p>
                </div>
            </form>
        </SettingsLayout>
    </AppLayout>
</template>
