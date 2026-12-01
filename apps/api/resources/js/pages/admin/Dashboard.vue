<script setup lang="ts">
// Resumo do admin (preenchido na tarefa seguinte). Mostra os códigos de recuperação logo a seguir a configurar o segundo fator.
import type { SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<SharedData>();
const codes = computed(() => page.props.flash?.recovery_codes ?? null);
</script>

<template>
    <Head title="Admin QMenu" />
    <main class="mx-auto grid max-w-5xl gap-6 p-6">
        <h1 class="font-display text-[26px] font-bold">Admin QMenu</h1>
        <section v-if="codes" class="grid gap-2 rounded-xl bg-qm-accent-soft p-5" role="status">
            <b>Guarde estes códigos de recuperação num sítio seguro.</b>
            <p class="text-sm">Cada um serve uma vez, se perder o telemóvel. Não voltam a ser mostrados.</p>
            <ul class="grid grid-cols-2 gap-1 font-mono sm:grid-cols-4">
                <li v-for="c in codes" :key="c" class="select-all">{{ c }}</li>
            </ul>
        </section>
    </main>
</template>
