<script setup lang="ts">
// Definições · Perfil: nome e email da conta.
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type SharedData, type User } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

defineProps<{ mustVerifyEmail: boolean; status?: string }>();

const page = usePage<SharedData>();
const user = page.props.auth.user as User;
const form = useForm({ name: user.name, email: user.email });
const submit = () => form.patch(route('profile.update'), { preserveScroll: true });
const field = 'min-h-11 w-full rounded-md border-[1.5px] border-input bg-background px-3';
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: 'Definições', href: '/settings/profile' }, { title: 'Perfil', href: '/settings/profile' }]">
        <Head title="Perfil" />

        <SettingsLayout>
            <form class="grid gap-5 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="submit">
                <header class="grid gap-1">
                    <h2 class="text-lg font-bold">Perfil</h2>
                    <p class="text-sm text-muted-foreground">O seu nome aparece à equipa do restaurante. O email serve para entrar e para receber avisos.</p>
                </header>

                <div class="grid gap-1.5">
                    <label for="name" class="font-semibold">Nome</label>
                    <input id="name" v-model="form.name" required autocomplete="name" placeholder="Nome e apelido" :class="field" :aria-invalid="form.errors.name ? 'true' : undefined" />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="grid gap-1.5">
                    <label for="email" class="font-semibold">Email</label>
                    <input id="email" v-model="form.email" type="email" required autocomplete="username" :class="field" :aria-invalid="form.errors.email ? 'true' : undefined" />
                    <InputError :message="form.errors.email" />
                </div>

                <div v-if="mustVerifyEmail && !user.email_verified_at" class="grid gap-1 rounded-md bg-qm-accent-soft px-4 py-3 text-sm text-qm-accent-text">
                    <p>
                        O seu email ainda não está confirmado.
                        <Link :href="route('verification.send')" method="post" as="button" class="font-semibold underline underline-offset-4">Enviar de novo o email de confirmação</Link>
                    </p>
                    <p v-if="status === 'verification-link-sent'" class="font-semibold">Enviámos um link novo para o seu email.</p>
                </div>

                <div class="flex items-center gap-4">
                    <button type="submit" class="min-h-11 rounded-md bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing">Guardar</button>
                    <p v-if="form.recentlySuccessful" role="status" class="text-sm font-medium text-qm-success">Guardado.</p>
                </div>
            </form>

            <DeleteUser />
        </SettingsLayout>
    </AppLayout>
</template>
