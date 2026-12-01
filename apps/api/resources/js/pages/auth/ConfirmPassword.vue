<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => {
            form.reset();
        },
    });
};
</script>

<template>
    <AuthLayout title="Confirme a palavra-passe" description="Esta área é protegida. Confirme a sua palavra-passe para continuar.">
        <Head title="Confirmar palavra-passe" />

        <form class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="password">Palavra-passe</Label>
                <PasswordInput id="password" v-model="form.password" autocomplete="current-password" autofocus />
                <InputError :message="form.errors.password" />
            </div>

            <Button type="submit" class="min-h-11 w-full text-base" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Confirmar
            </Button>
        </form>
    </AuthLayout>
</template>
