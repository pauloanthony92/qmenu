<script setup lang="ts">
// Avisos em tempo real em todo o painel: toca o sino, diz o aviso em voz alta (se ligado)
// e atualiza a página dos pedidos ao vivo.
// Uma só subscrição do canal do restaurante (Reverb) para todas as páginas.
import { playBell, unlockBellOnFirstGesture } from '@/composables/useBell';
import { announce, callAnswered, itemsPhrase, peoplePart, remindCall, tablePart, unlockVoiceOnFirstGesture, whoPart, type Part } from '@/composables/useVoice';
import type { SharedData } from '@/types';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import { router, usePage } from '@inertiajs/vue3';
import { onMounted, watch } from 'vue';

type Item = { name: string | Record<string, string>; quantity: number };
type Who = { table?: string | null; kind?: string; pickup_name?: string | null; pickup?: { name?: string | null } | null };
type Payload = Who & {
    type?: string;
    order?: Who & { status?: string; items?: Item[]; pickup?: { name?: string | null; paid?: boolean } | null };
    call?: { id?: string | number; table?: string | null };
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
                    if (inKitchen()) announce([whoPart(p.order), { text: `${itemsPhrase(p.order.items)}.` }]);
                    else {
                        const takeaway = p.order.kind === 'takeaway';
                        const parts: Part[] = takeaway ? [{ clip: 'nova-encomenda', text: 'Nova encomenda para levantar.' }] : [{ clip: 'novo-pedido', text: 'Novo pedido.' }, whoPart(p.order)];
                        if (takeaway && p.order.pickup?.paid) parts.push({ clip: 'ja-paga', text: 'Já está paga.' });
                        if (pending) parts.push({ clip: 'falta-aceitar', text: 'Falta aceitar.' });
                        announce(parts);
                    }
                }
                if (!pending) window.dispatchEvent(new CustomEvent('qmenu:order-placed'));
            } else if (p?.status === 'received' && inKitchen()) {
                // O balcão aceitou: chegou à cozinha.
                playBell('order');
                announce([whoPart(p), { text: `${itemsPhrase(p.items)}.` }]);
                window.dispatchEvent(new CustomEvent('qmenu:order-placed'));
            } else if (p?.type === 'reservation') {
                // Pedido de reserva novo (as respostas da equipa não tocam).
                if (p.status === 'pending' && !inKitchen()) {
                    playBell('waiter');
                    announce([{ clip: 'reserva', text: 'Novo pedido de reserva.' }, ...(p.party_size ? [peoplePart(p.party_size)] : [])]);
                }
            } else if (p?.call?.table) {
                if (!inKitchen()) {
                    playBell('waiter');
                    announce([tablePart(p.call.table), { clip: 'a-chamar', text: 'Está a chamar.' }]);
                    if (p.call.id !== undefined) remindCall(p.call.id, p.call.table);
                }
            } else if (p?.call?.id !== undefined) {
                // Alguém respondeu à chamada: cancela o lembrete.
                callAnswered(p.call.id);
            } else if (p?.status === 'ready') {
                if (!inKitchen()) {
                    playBell('ready');
                    announce(p.kind === 'takeaway' ? [{ clip: 'pronta-levantar', text: 'Encomenda pronta para levantar.' }, whoPart(p)] : [whoPart(p), { clip: 'pronto', text: 'Pedido pronto para servir.' }]);
                }
            } else if (p?.status === 'awaiting_staff') {
                // O cliente vai pagar ao empregado: a sala tem de ir à mesa.
                if (!inKitchen()) {
                    playBell('waiter');
                    announce(p.table ? [tablePart(p.table), { clip: 'pagar-empregado', text: 'Quer pagar ao empregado.' }] : [{ clip: 'cliente-pagar-empregado', text: 'Um cliente quer pagar ao empregado.' }]);
                }
            } else if (p?.status === 'succeeded' && p?.invoice_status === 'pending') {
                if (!inKitchen()) {
                    playBell('paid');
                    announce(p.table ? [tablePart(p.table), { clip: 'pagou', text: 'Pagou a conta.' }] : [{ clip: 'pagamento', text: 'Pagamento recebido.' }]);
                }
            }

            // Atualizar: a página dos pedidos inteira; noutras páginas, só o contador de chamadas.
            if (onLive()) router.reload({ preserveUrl: true });
            else if (p?.call) router.reload({ only: ['waiter_calls'], preserveUrl: true });
            else if (p?.order || p?.status) router.reload({ only: ['pending_orders', 'pending_reservations'], preserveUrl: true });
        },
    );
}

// Ligação ao servidor dos avisos: avisa se cair mais de 20 segundos, e quando volta.
const status = useConnectionStatus();
let lostTimer: ReturnType<typeof setTimeout> | undefined;
let lostSaid = false;
let wasConnected = false;
watch(status, (s) => {
    if (s === 'connected') {
        clearTimeout(lostTimer);
        if (lostSaid) announce([{ clip: 'ligacao-restabelecida', text: 'Ligação restabelecida.' }], 0);
        lostSaid = false;
        wasConnected = true;
    } else if (wasConnected && !lostTimer) {
        lostTimer = setTimeout(() => {
            lostTimer = undefined;
            if (status.value !== 'connected') {
                lostSaid = true;
                announce([{ clip: 'ligacao-perdida', text: 'Ligação perdida. Os avisos podem atrasar.' }], 0);
            }
        }, 20_000);
    }
});
</script>

<template>
    <span hidden></span>
</template>
