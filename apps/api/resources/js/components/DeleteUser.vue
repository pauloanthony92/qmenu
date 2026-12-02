<script setup lang="ts">
// Apagar a conta pessoal (pede a palavra-passe). Os restaurantes não são apagados por aqui.
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/vue3';

const form = useForm({ password: '' });
const deleteUser = () =>
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onFinish: () => form.reset(),
    });
const closeModal = () => {
    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="grid gap-3 rounded-xl p-5 ring-1 ring-inset ring-qm-danger" aria-labelledby="apagar-titulo">
        <h2 id="apagar-titulo" class="text-lg font-bold text-qm-danger">Apagar a conta</h2>
        <p class="text-sm text-muted-foreground">
            Apaga a sua conta pessoal e deixa de conseguir entrar. Não cancela a mensalidade do restaurante: para isso use
            <a href="/mensalidade" class="font-semibold underline underline-offset-4">Mensalidade</a>.
        </p>
        <Dialog>
            <DialogTrigger as-child>
                <button type="button" class="min-h-11 justify-self-start rounded-md px-4 font-semibold text-qm-danger ring-[1.5px] ring-inset ring-qm-danger hover:bg-qm-danger-soft">
                    Apagar a minha conta
                </button>
            </DialogTrigger>
            <DialogContent>
                <form class="grid gap-5" @submit.prevent="deleteUser">
                    <DialogHeader class="grid gap-2">
                        <DialogTitle>Apagar a sua conta?</DialogTitle>
                        <DialogDescription>Não é possível desfazer. Escreva a sua palavra-passe para confirmar.</DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-1.5">
                        <label for="apagar-password" class="font-semibold">Palavra-passe</label>
                        <PasswordInput id="apagar-password" v-model="form.password" autocomplete="current-password" />
                        <InputError :message="form.errors.password" />
                    </div>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <button type="button" class="min-h-11 rounded-md px-4 font-semibold ring-1 ring-inset ring-border" @click="closeModal">Cancelar</button>
                        </DialogClose>
                        <button type="submit" class="min-h-11 rounded-md bg-qm-danger px-4 font-semibold text-white disabled:opacity-60" :disabled="form.processing">
                            Apagar a conta
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
