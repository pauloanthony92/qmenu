<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

defineProps<{
    status?: string;
}>();

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <AuthLayout title="Esqueci-me da palavra-passe" description="Indique o seu email. Enviamos uma ligação para criar uma nova palavra-passe.">
        <Head title="Recuperar palavra-passe" />

        <p v-if="status" role="status" class="rounded-md bg-qm-success-soft px-4 py-3 text-sm font-medium text-qm-success">{{ status }}</p>

        <form class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input id="email" v-model="form.email" type="email" name="email" required autocomplete="email" autofocus placeholder="nome@restaurante.pt" />
                <InputError :message="form.errors.email" />
            </div>

            <Button type="submit" class="min-h-11 w-full text-base" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Enviar ligação
            </Button>
        </form>

        <p class="text-center text-sm text-muted-foreground">
            Lembrou-se?
            <TextLink :href="route('login')" class="font-semibold">Voltar a entrar</TextLink>
        </p>
    </AuthLayout>
</template>
