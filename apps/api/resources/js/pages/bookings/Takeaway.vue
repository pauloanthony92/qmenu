<script setup lang="ts">
// Encomendas para levantar: a lista por hora de levantamento e as regras (ligar, pagamento, tempo de preparação).
import { money, useLiveOrders } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Status = 'pending' | 'received' | 'preparing' | 'ready' | 'served' | 'cancelled';
type TakeawayOrder = {
    id: string;
    number: number;
    status: Status;
    pickup_date: string;
    pickup_time: string;
    name: string;
    phone: string;
    total_cents: number;
    paid: boolean;
    items: { quantity: number; name: string; options: string[]; note: string | null }[];
};

const props = defineProps<{
    settings: { enabled: boolean; payment: 'pickup' | 'online'; lead_minutes: number; online_available: boolean; link: string };
    can_edit: boolean;
    orders: TakeawayOrder[];
}>();

useLiveOrders();

const form = useForm({ enabled: props.settings.enabled, payment: props.settings.payment, lead_minutes: props.settings.lead_minutes });
const save = () => form.put('/encomendas', { preserveScroll: true });

const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Lisbon' }).format(new Date());
const dayLabel = (d: string) =>
    d === today ? 'Hoje' : new Intl.DateTimeFormat('pt-PT', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${d}T12:00:00`));

const open = computed(() => props.orders.filter((o) => !['served', 'cancelled'].includes(o.status)));
const done = computed(() => props.orders.filter((o) => ['served', 'cancelled'].includes(o.status)));
const days = computed(() => {
    const map = new Map<string, TakeawayOrder[]>();
    open.value.forEach((o) => map.set(o.pickup_date, [...(map.get(o.pickup_date) ?? []), o]));
    return [...map.entries()];
});

const STATUS: Record<Status, { label: string; cls: string }> = {
    pending: { label: 'Por confirmar', cls: 'bg-qm-accent-soft text-qm-accent-text' },
    received: { label: 'Nova', cls: 'bg-qm-accent-soft text-qm-accent-text' },
    preparing: { label: 'Em preparação', cls: 'bg-secondary' },
    ready: { label: 'Pronta a levantar', cls: 'bg-qm-success-soft text-qm-success' },
    served: { label: 'Levantada', cls: 'bg-secondary text-muted-foreground' },
    cancelled: { label: 'Cancelada', cls: 'bg-qm-danger-soft text-qm-danger' },
};
const NEXT: Partial<Record<Status, { to: Status; label: string }>> = {
    received: { to: 'preparing', label: 'Começar' },
    preparing: { to: 'ready', label: 'Está pronta' },
    ready: { to: 'served', label: 'Foi levantada' },
};

const busy = ref<string | null>(null);
function move(o: TakeawayOrder, status: Status) {
    busy.value = o.id;
    router.post(`/pedidos/${o.id}/estado`, { status }, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
function accept(o: TakeawayOrder) {
    busy.value = o.id;
    router.post(`/pedidos/${o.id}/aceitar`, {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
const copied = ref(false);
async function copyLink() {
    try {
        await navigator.clipboard.writeText(props.settings.link);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        /* sem acesso à área de transferência: o link continua visível */
    }
}
</script>

<template>
    <Head title="Encomendas" />
    <AppLayout :breadcrumbs="[{ title: 'Encomendas', href: '/encomendas' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <header class="flex flex-wrap items-end justify-between gap-3 border-b border-border pb-4">
                <div>
                    <h1 class="font-display text-[26px] font-bold tracking-tight">Encomendas</h1>
                    <p class="text-muted-foreground">O cliente escolhe os pratos e a hora, e vem buscar ao restaurante.</p>
                </div>
            </header>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                <section class="grid gap-4" aria-labelledby="h-lista">
                    <h2 id="h-lista" class="sr-only">Encomendas por levantar</h2>
                    <div v-if="!open.length" class="grid justify-items-start gap-2 rounded-xl bg-card p-6 ring-1 ring-inset ring-border">
                        <b class="font-display text-xl">Sem encomendas por levantar</b>
                        <p class="text-muted-foreground">
                            {{ settings.enabled ? 'As encomendas novas aparecem aqui e na Cozinha, com a hora a que o cliente vem buscar.' : 'Ligue as encomendas ao lado para os clientes poderem encomendar pelo menu.' }}
                        </p>
                    </div>

                    <div v-for="[day, list] in days" :key="day" class="grid gap-3">
                        <h3 class="font-mono text-[12px] uppercase tracking-wider text-muted-foreground first-letter:uppercase">{{ dayLabel(day) }} · {{ list.length }} {{ list.length === 1 ? 'encomenda' : 'encomendas' }}</h3>
                        <article v-for="o in list" :key="o.id" class="grid gap-3 rounded-xl bg-card p-4 ring-1 ring-inset ring-border" :class="o.status === 'ready' && 'ring-2 ring-qm-success'">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="grid gap-0.5">
                                    <span class="font-display text-[26px] font-bold leading-none tabular-nums">{{ o.pickup_time }}</span>
                                    <span class="font-semibold">{{ o.name }} · nº {{ o.number }}</span>
                                    <a :href="`tel:${o.phone}`" class="text-sm text-muted-foreground underline underline-offset-4">{{ o.phone }}</a>
                                </div>
                                <div class="grid justify-items-end gap-1.5">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="STATUS[o.status].cls">{{ STATUS[o.status].label }}</span>
                                    <span class="text-sm tabular-nums">{{ money(o.total_cents) }} · {{ o.paid ? 'paga online' : 'paga ao levantar' }}</span>
                                </div>
                            </div>
                            <ul class="grid gap-1 border-t border-border pt-3 text-sm">
                                <li v-for="(it, i) in o.items" :key="i">
                                    <b class="tabular-nums">{{ it.quantity }}×</b> {{ it.name }}
                                    <span v-if="it.options.length || it.note" class="text-muted-foreground"> · {{ [...it.options, it.note].filter(Boolean).join(' · ') }}</span>
                                </li>
                            </ul>
                            <div class="flex flex-wrap gap-2">
                                <button v-if="o.status === 'pending'" type="button" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="busy === o.id" @click="accept(o)">Aceitar</button>
                                <button v-else-if="NEXT[o.status]" type="button" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="busy === o.id" @click="move(o, NEXT[o.status]!.to)">
                                    {{ NEXT[o.status]!.label }}
                                </button>
                            </div>
                        </article>
                    </div>

                    <details v-if="done.length" class="rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                        <summary class="cursor-pointer font-semibold">Levantadas e canceladas hoje ({{ done.length }})</summary>
                        <ul class="mt-3 grid gap-2 text-sm">
                            <li v-for="o in done" :key="o.id" class="flex flex-wrap justify-between gap-2 border-t border-border pt-2">
                                <span>{{ o.pickup_time }} · {{ o.name }} · nº {{ o.number }}</span>
                                <span class="text-muted-foreground">{{ STATUS[o.status].label }} · {{ money(o.total_cents) }}</span>
                            </li>
                        </ul>
                    </details>
                </section>

                <section class="grid gap-5 rounded-xl bg-card p-6 ring-1 ring-inset ring-border" aria-labelledby="h-regras">
                    <h2 id="h-regras" class="font-display text-[22px] font-bold">Regras</h2>
                    <form class="grid gap-5" @submit.prevent="save">
                        <label class="flex items-start gap-3">
                            <input v-model="form.enabled" type="checkbox" class="mt-1 size-5 accent-[hsl(var(--primary))]" :disabled="!can_edit" />
                            <span class="grid">
                                <b>Aceitar encomendas</b>
                                <small class="text-muted-foreground">Aparece o botão “Encomendar para levantar” no menu público.</small>
                            </span>
                        </label>

                        <fieldset class="grid gap-2" :disabled="!can_edit">
                            <legend class="mb-2 font-semibold">Pagamento</legend>
                            <label class="grid cursor-pointer grid-cols-[18px_1fr] items-center gap-3 rounded-md bg-background p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary">
                                <input v-model="form.payment" type="radio" value="pickup" class="accent-[hsl(var(--primary))]" />
                                <span class="grid"><b>Ao levantar</b><small class="text-muted-foreground">O cliente paga no restaurante, como quiser.</small></span>
                            </label>
                            <label
                                class="grid grid-cols-[18px_1fr] items-center gap-3 rounded-md bg-background p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary"
                                :class="settings.online_available ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'"
                            >
                                <input v-model="form.payment" type="radio" value="online" :disabled="!settings.online_available" class="accent-[hsl(var(--primary))]" />
                                <span class="grid">
                                    <b>Online, ao encomendar</b>
                                    <small class="text-muted-foreground">
                                        {{ settings.online_available ? 'MB WAY ou cartão. A encomenda só chega à cozinha depois de paga.' : 'Precisa do Stripe ligado em Pagamentos e faturação.' }}
                                    </small>
                                </span>
                            </label>
                            <p v-if="form.errors.payment" class="text-sm font-medium text-qm-danger">{{ form.errors.payment }}</p>
                        </fieldset>

                        <div class="grid gap-1.5">
                            <label for="lead" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">
                                Tempo de preparação <small class="font-normal text-muted-foreground">a primeira hora possível para levantar</small>
                            </label>
                            <div class="flex items-center gap-2">
                                <input id="lead" v-model.number="form.lead_minutes" type="number" min="5" max="240" step="5" inputmode="numeric" :disabled="!can_edit" class="min-h-11 w-28 rounded-md border-[1.5px] border-input bg-background px-3 tabular-nums" :aria-invalid="!!form.errors.lead_minutes" />
                                <span>minutos</span>
                            </div>
                            <p v-if="form.errors.lead_minutes" class="text-sm font-medium text-qm-danger">{{ form.errors.lead_minutes }}</p>
                            <p class="text-xs text-muted-foreground">O cliente escolhe uma hora de hoje dentro do seu horário, de 15 em 15 minutos.</p>
                        </div>

                        <button v-if="can_edit" type="submit" class="justify-self-start rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing">Guardar</button>
                        <p v-else class="text-sm text-muted-foreground">Só o dono ou o gerente mudam estas regras.</p>
                    </form>

                    <div v-if="settings.enabled" class="grid gap-2 border-t border-border pt-5">
                        <b>Link para partilhar</b>
                        <p class="text-sm text-muted-foreground">Para pôr no Instagram, no WhatsApp ou no Google.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="min-w-0 break-all rounded-md bg-secondary px-3 py-2 text-sm">{{ settings.link }}</code>
                            <button type="button" class="min-h-10 rounded-md px-3 font-semibold ring-[1.5px] ring-inset ring-border" @click="copyLink">{{ copied ? 'Copiado' : 'Copiar' }}</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
