<script setup lang="ts">
// Avisos em tempo real em todo o painel: toca o sino e atualiza a página dos pedidos ao vivo.
// Uma só subscrição do canal do restaurante (Reverb) para todas as páginas.
import { playBell, unlockBellOnFirstGesture } from '@/composables/useBell';
import type { SharedData } from '@/types';
import { useEcho } from '@laravel/echo-vue';
import { router, usePage } from '@inertiajs/vue3';
import { onMounted } from 'vue';

type Payload = { order?: unknown; call?: { table?: string }; status?: string; invoice_status?: string; id?: string };

const page = usePage<SharedData>();
const restaurantId = page.props.restaurant?.id;
const onLive = () => page.url.startsWith('/pedidos');
const inKitchen = () => page.url.startsWith('/pedidos/cozinha');

onMounted(unlockBellOnFirstGesture);

if (restaurantId) {
    useEcho<Payload>(
        `restaurants.${restaurantId}.orders`,
        ['.order.placed', '.order.status', '.table.closed', '.waiter.called', '.waiter.answered', '.payment.updated'],
        (p) => {
            // Que sino toca. Na Cozinha só interessam os pedidos novos.
            if (p?.order) {
                playBell('order');
                window.dispatchEvent(new CustomEvent('qmenu:order-placed'));
            } else if (p?.call?.table) {
                if (!inKitchen()) playBell('waiter');
            } else if (p?.status === 'ready') {
                if (!inKitchen()) playBell('ready');
            } else if (p?.status === 'succeeded' && p?.invoice_status === 'pending') {
                if (!inKitchen()) playBell('paid');
            }

            // Atualizar: a página dos pedidos inteira; noutras páginas, só o contador de chamadas.
            if (onLive()) router.reload({ preserveUrl: true });
            else if (p?.call) router.reload({ only: ['waiter_calls'], preserveUrl: true });
        },
    );
}
</script>

<template>
    <span hidden></span>
</template>
