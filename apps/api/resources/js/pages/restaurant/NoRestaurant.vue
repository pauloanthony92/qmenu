<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Sem restaurante" />
    <AppLayout>
        <div class="grid min-h-[60vh] place-items-center p-6">
            <div class="grid max-w-md gap-3 text-center">
                <h1 class="font-display text-3xl font-bold">Ainda não faz parte de nenhum restaurante</h1>
                <p class="text-muted-foreground">Peça ao dono ou ao gerente do restaurante para o adicionar à equipa. Depois, volte a entrar.</p>
            </div>
        </div>
    </AppLayout>
</template>
