<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';

const page = usePage<{ publicUrl: string }>();
import { LoaderCircle } from 'lucide-vue-next';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthBase title="Entrar" description="Bem-vindo de volta. Entre para ver os pedidos e o menu do seu restaurante.">
        <Head title="Entrar" />

        <p v-if="status" role="status" class="rounded-md bg-qm-success-soft px-4 py-3 text-sm font-medium text-qm-success">{{ status }}</p>

        <form class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input id="email" v-model="form.email" type="email" required autofocus autocomplete="email" placeholder="nome@restaurante.pt" />
                <InputError :message="form.errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-baseline justify-between gap-2">
                    <Label for="password">Palavra-passe</Label>
                    <TextLink v-if="canResetPassword" :href="route('password.request')" class="text-sm">Esqueci-me da palavra-passe</TextLink>
                </div>
                <PasswordInput id="password" v-model="form.password" autocomplete="current-password" />
                <InputError :message="form.errors.password" />
            </div>

            <label class="flex items-center gap-2.5 text-sm">
                <input v-model="form.remember" type="checkbox" class="size-4 accent-[hsl(var(--primary))]" />
                Manter sessão iniciada neste dispositivo
            </label>

            <Button type="submit" class="min-h-11 w-full text-base" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Entrar
            </Button>
        </form>

        <p class="rounded-md bg-card px-4 py-3 text-center text-sm ring-1 ring-inset ring-border">
            Ainda não é cliente?
            <a :href="`${page.props.publicUrl}/#pedir`" class="font-semibold underline underline-offset-4">Peça uma apresentação</a>
        </p>
    </AuthBase>
</template>
