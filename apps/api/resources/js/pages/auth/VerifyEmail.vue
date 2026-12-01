<script setup lang="ts">
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

defineProps<{
    status?: string;
}>();

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};
</script>

<template>
    <AuthLayout title="Confirme o seu email" description="Enviámos uma ligação para o seu email. Abra-a para confirmar a conta (veja também o spam).">
        <Head title="Confirmar email" />

        <p v-if="status === 'verification-link-sent'" role="status" class="rounded-md bg-qm-success-soft px-4 py-3 text-sm font-medium text-qm-success">
            Enviámos uma nova ligação para o seu email.
        </p>

        <form class="grid gap-4" @submit.prevent="submit">
            <Button type="submit" variant="secondary" class="min-h-11 w-full" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Enviar de novo
            </Button>
            <TextLink :href="route('logout')" method="post" as="button" class="mx-auto block text-sm">Sair</TextLink>
        </form>
    </AuthLayout>
</template>
