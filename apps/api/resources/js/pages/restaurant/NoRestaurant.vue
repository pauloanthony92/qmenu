<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Sem restaurante" />
    <AppLayout>
        <div class="grid min-h-[60vh] place-items-center p-6">
            <div class="grid max-w-md gap-3 text-center">
                <h1 class="font-display text-3xl font-bold">Ainda não faz parte de nenhum restaurante</h1>
                <p class="text-muted-foreground">É dono de um restaurante? Crie-o agora: 14 dias grátis, sem cartão.</p>
                <Link href="/registo/restaurante" class="justify-self-center rounded-md bg-primary px-5 py-3 font-semibold text-primary-foreground">Criar o meu restaurante</Link>
                <p class="text-sm text-muted-foreground">Trabalha num restaurante? Peça ao dono ou ao gerente para o adicionar à equipa.</p>
            </div>
        </div>
    </AppLayout>
</template>
