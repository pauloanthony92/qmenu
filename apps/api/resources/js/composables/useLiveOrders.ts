import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Mantém a Sala e a Cozinha atualizadas: ouve o canal privado do restaurante (Reverb)
 * e recarrega só os dados da página. Se o WebSocket falhar, recarrega a cada 20 segundos.
 */
export function useLiveOrders(onNewOrder?: () => void) {
    const now = ref(Date.now());
    let clock: ReturnType<typeof setInterval> | undefined;
    let fallback: ReturnType<typeof setInterval> | undefined;

    // Os avisos em tempo real chegam pelo LiveEvents (no layout): aqui só se reage ao pedido novo.
    const placed = () => onNewOrder?.();

    onMounted(() => {
        clock = setInterval(() => (now.value = Date.now()), 30_000);
        // Se o WebSocket falhar, recarrega a cada 20 segundos.
        fallback = setInterval(() => router.reload({ preserveUrl: true }), 20_000);
        window.addEventListener('qmenu:order-placed', placed);
    });
    onBeforeUnmount(() => {
        clearInterval(clock);
        clearInterval(fallback);
        window.removeEventListener('qmenu:order-placed', placed);
    });

    return { now };
}

const euro = new Intl.NumberFormat('pt-PT', { style: 'currency', currency: 'EUR' });
export const money = (cents: number) => euro.format(cents / 100);

export const minutesSince = (iso: string | null, now: number) => (iso ? Math.max(0, Math.floor((now - new Date(iso).getTime()) / 60_000)) : 0);

export const since = (iso: string | null, now: number) => {
    const m = minutesSince(iso, now);
    return m < 1 ? 'agora' : `há ${m} min`;
};
