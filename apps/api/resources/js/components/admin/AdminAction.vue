<script setup lang="ts">
// Botão de uma ação do admin: abre uma confirmação (com motivo, quando é obrigatório) antes de enviar.
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    url: string;
    label: string;
    confirm: string;
    reason?: boolean;
    days?: boolean;
    danger?: boolean;
    disabled?: boolean;
    disabledHint?: string;
}>();
const open = ref(false);
const form = useForm({ reason: '', days: 14 });
const submit = () =>
    form.post(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
</script>

<template>
    <div class="grid gap-2">
        <button
            v-if="!open"
            type="button"
            class="justify-self-start rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset disabled:opacity-50"
            :class="danger ? 'text-qm-danger ring-qm-danger/50 hover:bg-qm-danger-soft' : 'ring-border hover:bg-secondary'"
            :disabled="disabled"
            :title="disabled ? disabledHint : undefined"
            @click="open = true"
        >
            {{ label }}
        </button>
        <form v-else class="grid gap-2 rounded-md bg-background p-3 ring-1 ring-inset ring-border" @submit.prevent="submit">
            <p class="text-sm font-semibold">{{ confirm }}</p>
            <template v-if="reason">
                <label :for="`motivo-${url}`" class="text-sm">Motivo (fica registado e vai no email)</label>
                <textarea :id="`motivo-${url}`" v-model="form.reason" rows="2" maxlength="500" required class="rounded-md border-[1.5px] border-input bg-card p-2 text-sm" />
                <p v-if="form.errors.reason" class="text-sm font-medium text-qm-danger">{{ form.errors.reason }}</p>
            </template>
            <template v-if="days">
                <label :for="`dias-${url}`" class="text-sm">Dias grátis a acrescentar</label>
                <input :id="`dias-${url}`" v-model.number="form.days" type="number" min="1" max="90" class="min-h-10 w-28 rounded-md border-[1.5px] border-input bg-card px-2" />
                <p v-if="form.errors.days" class="text-sm font-medium text-qm-danger">{{ form.errors.days }}</p>
            </template>
            <p v-if="(form.errors as Record<string, string>).action" class="text-sm font-medium text-qm-danger">{{ (form.errors as Record<string, string>).action }}</p>
            <div class="flex gap-2">
                <button type="submit" class="rounded-md px-3 py-2 text-sm font-semibold disabled:opacity-60" :class="danger ? 'bg-qm-danger text-white' : 'bg-primary text-primary-foreground'" :disabled="form.processing">
                    Confirmar
                </button>
                <button type="button" class="px-2 text-sm text-muted-foreground" @click="open = false">Cancelar</button>
            </div>
        </form>
    </div>
</template>
