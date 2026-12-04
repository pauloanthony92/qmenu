<script setup lang="ts">
// Avisos em tempo real em todo o painel: toca o sino, diz o aviso em voz alta (se ligado)
// e atualiza a página dos pedidos ao vivo.
// Uma só subscrição do canal do restaurante (Reverb) para todas as páginas.
import { playBell, unlockBellOnFirstGesture } from '@/composables/useBell';
import { itemsPhrase, say, unlockVoiceOnFirstGesture, whoPhrase } from '@/composables/useVoice';
import type { SharedData } from '@/types';
import { useEcho } from '@laravel/echo-vue';
import { router, usePage } from '@inertiajs/vue3';
import { onMounted } from 'vue';

type Item = { name: string | Record<string, string>; quantity: number };
type Who = { table?: string | null; kind?: string; pickup_name?: string | null; pickup?: { name?: string | null } | null };
type Payload = Who & {
    type?: string;
    order?: Who & { status?: string; items?: Item[] };
    call?: { table?: string | null };
    status?: string;
    invoice_status?: string;
    id?: string;
    items?: Item[];
    party_size?: number;
};

const page = usePage<SharedData>();
const restaurantId = page.props.restaurant?.id;
const onLive = () => ['/pedidos', '/encomendas', '/reservas'].some((p) => page.url.startsWith(p));
const inKitchen = () => page.url.startsWith('/pedidos/cozinha');

onMounted(() => {
    unlockBellOnFirstGesture();
    unlockVoiceOnFirstGesture();
});

if (restaurantId) {
    useEcho<Payload>(
        `restaurants.${restaurantId}.orders`,
        ['.order.placed', '.order.status', '.table.closed', '.waiter.called', '.waiter.answered', '.payment.updated', '.reservation.changed'],
        (p) => {
            // Que sino toca. Na Cozinha só interessam os pedidos novos.
            if (p?.order) {
                const pending = p.order.status === 'pending';
                if (!(pending && inKitchen())) {
                    playBell('order');
                    const line = `${whoPhrase(p.order)}: ${itemsPhrase(p.order.items)}.`;
                    say(inKitchen() ? line : `Novo pedido. ${line}${pending ? ' Falta aceitar.' : ''}`);
                }
                if (!pending) window.dispatchEvent(new CustomEvent('qmenu:order-placed'));
            } else if (p?.status === 'received' && inKitchen()) {
                // O balcão aceitou: chegou à cozinha.
                playBell('order');
                say(`${whoPhrase(p)}: ${itemsPhrase(p.items)}.`);
                window.dispatchEvent(new CustomEvent('qmenu:order-placed'));
            } else if (p?.type === 'reservation') {
                // Pedido de reserva novo (as respostas da equipa não tocam).
                if (p.status === 'pending' && !inKitchen()) {
                    playBell('waiter');
                    say(p.party_size ? `Novo pedido de reserva para ${p.party_size} ${p.party_size === 1 ? 'pessoa' : 'pessoas'}.` : 'Novo pedido de reserva.');
                }
            } else if (p?.call?.table) {
                if (!inKitchen()) {
                    playBell('waiter');
                    say(`Mesa ${p.call.table} está a chamar.`);
                }
            } else if (p?.status === 'ready') {
                if (!inKitchen()) {
                    playBell('ready');
                    say(p.kind === 'takeaway' ? `${whoPhrase(p)}: pronta para levantar.` : `${whoPhrase(p)}: pedido pronto para servir.`);
                }
            } else if (p?.status === 'awaiting_staff') {
                // O cliente vai pagar ao empregado: a sala tem de ir à mesa.
                if (!inKitchen()) {
                    playBell('waiter');
                    say(p.table ? `Mesa ${p.table} quer pagar ao empregado.` : 'Um cliente quer pagar ao empregado.');
                }
            } else if (p?.status === 'succeeded' && p?.invoice_status === 'pending') {
                if (!inKitchen()) {
                    playBell('paid');
                    say(p.table ? `Mesa ${p.table} pagou.` : 'Pagamento recebido.');
                }
            }

            // Atualizar: a página dos pedidos inteira; noutras páginas, só o contador de chamadas.
            if (onLive()) router.reload({ preserveUrl: true });
            else if (p?.call) router.reload({ only: ['waiter_calls'], preserveUrl: true });
            else if (p?.order || p?.status) router.reload({ only: ['pending_orders', 'pending_reservations'], preserveUrl: true });
        },
    );
}
</script>

<template>
    <span hidden></span>
</template>
