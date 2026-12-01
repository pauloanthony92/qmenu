<script setup lang="ts">
import HoursEditor, { type Period } from '@/components/HoursEditor.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps<{ hours: Period[] }>();
const page = usePage<SharedData>();
const form = useForm({ hours: props.hours.map((p) => ({ ...p })) });

const notice = ref<string | null>(null);
watch(
    () => page.props.flash?.success,
    (s) => {
        if (s) {
            notice.value = s;
            setTimeout(() => (notice.value = null), 4000);
        }
    },
);
const save = () => form.put('/horario', { preserveScroll: true });
</script>

<template>
    <Head title="Horário" />
    <AppLayout :breadcrumbs="[{ title: 'Horário', href: '/horario' }]">
        <div class="flex max-w-2xl flex-col gap-6 p-4 md:p-6">
            <header class="border-b border-border pb-4">
                <h1 class="font-display text-[26px] font-bold tracking-tight">Horário</h1>
                <p class="text-muted-foreground">Fora destas horas, o menu mostra-se mas não aceita pedidos.</p>
            </header>
            <form class="grid gap-6 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="save">
                <HoursEditor v-model="form.hours" :errors="form.errors" />
                <div class="flex items-center justify-end gap-3">
                    <span v-if="form.isDirty" class="text-sm text-muted-foreground">Alterações por guardar</span>
                    <button type="submit" class="rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing || !form.hours.length">
                        {{ form.processing ? 'A guardar…' : 'Guardar horário' }}
                    </button>
                </div>
            </form>
            <div v-if="notice" role="status" class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-md bg-foreground px-4 py-3 font-medium text-background shadow-lg">{{ notice }}</div>
        </div>
    </AppLayout>
</template>
