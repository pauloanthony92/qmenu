import type { SharedData } from '@/types';
import { useEcho } from '@laravel/echo-vue';
import { router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Mantém a Sala e a Cozinha atualizadas: ouve o canal privado do restaurante (Reverb)
 * e recarrega só os dados da página. Se o WebSocket falhar, recarrega a cada 20 segundos.
 */
export function useLiveOrders(onNewOrder?: () => void, onWaiterCall?: () => void) {
    const page = usePage<SharedData>();
    const now = ref(Date.now());
    let clock: ReturnType<typeof setInterval> | undefined;
    let fallback: ReturnType<typeof setInterval> | undefined;

    const reload = () => router.reload({ preserveUrl: true });

    const restaurantId = page.props.restaurant?.id;
    if (restaurantId) {
        useEcho<{ order?: unknown; call?: { table?: string } }>(
            `restaurants.${restaurantId}.orders`,
            ['.order.placed', '.order.status', '.table.closed', '.waiter.called', '.waiter.answered'],
            (payload) => {
                reload();
                // Só o evento de pedido novo traz o pedido completo; só a chamada nova traz a mesa.
                if (payload?.order) onNewOrder?.();
                if (payload?.call?.table) onWaiterCall?.();
            },
        );
    }

    onMounted(() => {
        clock = setInterval(() => (now.value = Date.now()), 30_000);
        fallback = setInterval(reload, 20_000);
    });
    onBeforeUnmount(() => {
        clearInterval(clock);
        clearInterval(fallback);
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
