<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

interface Props {
    token: string;
    email: string;
}

const props = defineProps<Props>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
});
const longEnough = computed(() => form.password.length >= 8);

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthLayout title="Nova palavra-passe" description="Escolha uma palavra-passe nova para a sua conta.">
        <Head title="Nova palavra-passe" />

        <form class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input id="email" v-model="form.email" type="email" name="email" autocomplete="email" readonly class="bg-secondary" />
                <InputError :message="form.errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Nova palavra-passe</Label>
                <PasswordInput id="password" v-model="form.password" autocomplete="new-password" autofocus describedby="password-ajuda" />
                <p id="password-ajuda" class="text-sm" :class="longEnough ? 'text-qm-success' : 'text-muted-foreground'">
                    {{ longEnough ? '✓ Pelo menos 8 caracteres' : 'Pelo menos 8 caracteres' }}
                </p>
                <InputError :message="form.errors.password" />
            </div>

            <Button type="submit" class="min-h-11 w-full text-base" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Guardar e entrar
            </Button>
        </form>
    </AuthLayout>
</template>
