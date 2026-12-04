<script setup lang="ts">
// Registo, passo 1 de 3: a conta do dono.
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ invitation: { email: string; token: string } }>();

const form = useForm({
    convite: props.invitation.token,
    name: '',
    password: '',
});
const longEnough = computed(() => form.password.length >= 8);

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthBase :step="1" wide title="Crie a sua conta" description="14 dias grátis, sem cartão. Depois, 29,99 € + IVA por mês (preço de lançamento), sem fidelização.">
        <Head title="Criar conta" />

        <template #aside>
            <ul class="hidden gap-3 md:grid">
                <li class="flex items-center gap-3"><span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-bold text-primary-foreground" aria-hidden="true">✓</span>Sem app: o cliente lê o QR e pede</li>
                <li class="flex items-center gap-3"><span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-bold text-primary-foreground" aria-hidden="true">✓</span>MB WAY, cartão e divisão da conta</li>
                <li class="flex items-center gap-3"><span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-bold text-primary-foreground" aria-hidden="true">✓</span>Menu publicado em menos de 30 minutos</li>
            </ul>
        </template>

        <form class="grid gap-5" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">O seu nome</Label>
                <Input id="name" v-model="form.name" type="text" required autofocus autocomplete="name" placeholder="Nome e apelido" />
                <InputError :message="form.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input id="email" :model-value="invitation.email" type="email" readonly aria-describedby="email-ajuda" class="bg-muted" />
                <p id="email-ajuda" class="text-sm text-muted-foreground">É o email do seu convite.</p>
                <InputError :message="form.errors.convite" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Palavra-passe</Label>
                <PasswordInput id="password" v-model="form.password" autocomplete="new-password" describedby="password-ajuda" />
                <p id="password-ajuda" class="text-sm" :class="longEnough ? 'text-qm-success' : 'text-muted-foreground'">
                    {{ longEnough ? '✓ Pelo menos 8 caracteres' : 'Pelo menos 8 caracteres' }}
                </p>
                <InputError :message="form.errors.password" />
            </div>

            <Button type="submit" class="min-h-11 w-full text-base" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Continuar
            </Button>
            <p class="text-center text-xs text-muted-foreground">A seguir: os dados do restaurante e o horário.</p>
        </form>

        <p class="rounded-md bg-card px-4 py-3 text-center text-sm ring-1 ring-inset ring-border">
            Já tem conta?
            <TextLink :href="route('login')" class="font-semibold">Entrar</TextLink>
        </p>
    </AuthBase>
</template>
