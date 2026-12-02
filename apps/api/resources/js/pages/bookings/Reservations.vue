<script setup lang="ts">
// Reservas de mesa: pedidos por responder primeiro, depois as confirmadas por dia, e as regras.
import { useLiveOrders } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Reservation = {
    id: string;
    status: 'pending' | 'confirmed' | 'declined' | 'cancelled';
    name: string;
    phone: string;
    email: string | null;
    party_size: number;
    date: string;
    time: string;
    past: boolean;
    note: string | null;
    decline_reason: string | null;
};

const props = defineProps<{
    settings: { enabled: boolean; max_party: number; link: string };
    can_edit: boolean;
    reservations: Reservation[];
}>();

useLiveOrders();

const form = useForm({ enabled: props.settings.enabled, max_party: props.settings.max_party });
const save = () => form.put('/reservas', { preserveScroll: true });

const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Lisbon' }).format(new Date());
const tomorrow = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Lisbon' }).format(new Date(Date.now() + 86_400_000));
const dayLabel = (d: string) =>
    d === today ? 'Hoje' : d === tomorrow ? 'Amanhã' : new Intl.DateTimeFormat('pt-PT', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${d}T12:00:00`));
const people = (n: number) => `${n} ${n === 1 ? 'pessoa' : 'pessoas'}`;

const pending = computed(() => props.reservations.filter((r) => r.status === 'pending'));
const confirmedDays = computed(() => {
    const map = new Map<string, Reservation[]>();
    props.reservations.filter((r) => r.status === 'confirmed').forEach((r) => map.set(r.date, [...(map.get(r.date) ?? []), r]));
    return [...map.entries()];
});
const closed = computed(() => props.reservations.filter((r) => r.status === 'declined' || r.status === 'cancelled'));

const busy = ref<string | null>(null);
function accept(r: Reservation) {
    busy.value = r.id;
    router.post(`/reservas/${r.id}/aceitar`, {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
const declining = ref<Reservation | null>(null);
const reason = ref('');
function decline() {
    if (!declining.value) return;
    busy.value = declining.value.id;
    router.post(`/reservas/${declining.value.id}/recusar`, { reason: reason.value || null }, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = null;
            declining.value = null;
            reason.value = '';
        },
    });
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
    <Head title="Reservas" />
    <AppLayout :breadcrumbs="[{ title: 'Reservas', href: '/reservas' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <header class="border-b border-border pb-4">
                <h1 class="font-display text-[26px] font-bold tracking-tight">Reservas</h1>
                <p class="text-muted-foreground">O cliente pede dia, hora e número de pessoas. A reserva só fica marcada depois de a aceitar.</p>
            </header>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                <div class="grid gap-6">
                    <section class="grid gap-3" aria-labelledby="h-pedidos">
                        <h2 id="h-pedidos" class="font-display text-xl font-bold">Por responder <span v-if="pending.length" class="tabular-nums">({{ pending.length }})</span></h2>
                        <p v-if="!pending.length" class="rounded-xl bg-card p-5 text-muted-foreground ring-1 ring-inset ring-border">
                            {{ settings.enabled ? 'Não há pedidos por responder.' : 'Ligue as reservas ao lado para os clientes poderem pedir mesa pelo menu.' }}
                        </p>
                        <article v-for="r in pending" :key="r.id" class="grid gap-3 rounded-xl bg-card p-4 ring-2 ring-inset ring-primary">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="grid gap-0.5">
                                    <span class="font-display text-[22px] font-bold leading-tight first-letter:uppercase">{{ dayLabel(r.date) }}, {{ r.time }}</span>
                                    <span class="font-semibold">{{ r.name }} · {{ people(r.party_size) }}</span>
                                    <span class="text-sm text-muted-foreground">
                                        <a :href="`tel:${r.phone}`" class="underline underline-offset-4">{{ r.phone }}</a>
                                        <template v-if="r.email"> · {{ r.email }}</template>
                                    </span>
                                </div>
                            </div>
                            <p v-if="r.note" class="rounded-md bg-secondary px-3 py-2 text-sm">“{{ r.note }}”</p>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60" :disabled="busy === r.id" @click="accept(r)">Aceitar</button>
                                <button type="button" class="min-h-11 rounded-md px-4 font-semibold ring-[1.5px] ring-inset ring-border disabled:opacity-60" :disabled="busy === r.id" @click="declining = r">Recusar</button>
                            </div>
                        </article>
                    </section>

                    <section class="grid gap-3" aria-labelledby="h-marcadas">
                        <h2 id="h-marcadas" class="font-display text-xl font-bold">Marcadas</h2>
                        <p v-if="!confirmedDays.length" class="rounded-xl bg-card p-5 text-muted-foreground ring-1 ring-inset ring-border">Ainda não há reservas marcadas.</p>
                        <div v-for="[day, list] in confirmedDays" :key="day" class="grid gap-2">
                            <h3 class="font-mono text-[12px] uppercase tracking-wider text-muted-foreground">
                                {{ dayLabel(day) }} · {{ people(list.reduce((a, r) => a + r.party_size, 0)) }}
                            </h3>
                            <ul class="grid divide-y divide-border rounded-xl bg-card ring-1 ring-inset ring-border">
                                <li v-for="r in list" :key="r.id" class="grid gap-1 p-4 sm:grid-cols-[64px_1fr_auto] sm:items-center sm:gap-4" :class="r.past && 'opacity-60'">
                                    <span class="font-display text-xl font-bold tabular-nums">{{ r.time }}</span>
                                    <span class="grid">
                                        <b>{{ r.name }} · {{ people(r.party_size) }}</b>
                                        <span class="text-sm text-muted-foreground"><a :href="`tel:${r.phone}`" class="underline underline-offset-4">{{ r.phone }}</a><template v-if="r.note"> · {{ r.note }}</template></span>
                                    </span>
                                    <button v-if="!r.past" type="button" class="justify-self-start text-sm font-semibold text-qm-danger underline underline-offset-4 sm:justify-self-end" @click="declining = r">Cancelar</button>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <details v-if="closed.length" class="rounded-xl bg-card p-4 ring-1 ring-inset ring-border">
                        <summary class="cursor-pointer font-semibold">Recusadas e canceladas ({{ closed.length }})</summary>
                        <ul class="mt-3 grid gap-2 text-sm">
                            <li v-for="r in closed" :key="r.id" class="flex flex-wrap justify-between gap-2 border-t border-border pt-2">
                                <span class="first-letter:uppercase">{{ dayLabel(r.date) }}, {{ r.time }} · {{ r.name }} · {{ people(r.party_size) }}</span>
                                <span class="text-muted-foreground">{{ r.status === 'declined' ? 'Recusada pelo restaurante' : 'Cancelada pelo cliente' }}</span>
                            </li>
                        </ul>
                    </details>
                </div>

                <section class="grid gap-5 rounded-xl bg-card p-6 ring-1 ring-inset ring-border" aria-labelledby="h-regras">
                    <h2 id="h-regras" class="font-display text-[22px] font-bold">Regras</h2>
                    <form class="grid gap-5" @submit.prevent="save">
                        <label class="flex items-start gap-3">
                            <input v-model="form.enabled" type="checkbox" class="mt-1 size-5 accent-[hsl(var(--primary))]" :disabled="!can_edit" />
                            <span class="grid">
                                <b>Aceitar pedidos de reserva</b>
                                <small class="text-muted-foreground">Aparece o botão “Reservar mesa” no menu público.</small>
                            </span>
                        </label>
                        <div class="grid gap-1.5">
                            <label for="max" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">
                                Máximo de pessoas <small class="font-normal text-muted-foreground">grupos maiores ligam para o restaurante</small>
                            </label>
                            <input id="max" v-model.number="form.max_party" type="number" min="1" max="50" inputmode="numeric" :disabled="!can_edit" class="min-h-11 w-28 rounded-md border-[1.5px] border-input bg-background px-3 tabular-nums" :aria-invalid="!!form.errors.max_party" />
                            <p v-if="form.errors.max_party" class="text-sm font-medium text-qm-danger">{{ form.errors.max_party }}</p>
                            <p class="text-xs text-muted-foreground">O cliente escolhe uma hora dentro do seu horário, de 30 em 30 minutos, até 60 dias à frente.</p>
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

        <!-- Recusar ou cancelar: motivo opcional, que o cliente vê -->
        <div v-if="declining" class="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4" @click.self="declining = null">
            <form role="dialog" aria-modal="true" aria-labelledby="h-recusar" class="grid w-full max-w-md gap-4 rounded-xl bg-card p-6 ring-1 ring-border" @submit.prevent="decline">
                <h2 id="h-recusar" class="font-display text-xl font-bold">{{ declining.status === 'confirmed' ? 'Cancelar' : 'Recusar' }} a reserva de {{ declining.name }}?</h2>
                <div class="grid gap-1.5">
                    <label for="motivo" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">Motivo <small class="font-normal text-muted-foreground">opcional, o cliente vê</small></label>
                    <input id="motivo" v-model="reason" maxlength="200" placeholder="Ex.: Estamos cheios a essa hora" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                </div>
                <p class="text-sm text-muted-foreground">O cliente vê a resposta na página da reserva. Se puder, ligue-lhe para <a :href="`tel:${declining.phone}`" class="underline underline-offset-4">{{ declining.phone }}</a>.</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="min-h-11 rounded-md px-4 font-semibold ring-1 ring-inset ring-border" @click="declining = null">Voltar</button>
                    <button type="submit" class="min-h-11 rounded-md bg-qm-danger px-4 font-semibold text-white disabled:opacity-60" :disabled="busy === declining.id">{{ declining.status === 'confirmed' ? 'Cancelar reserva' : 'Recusar' }}</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
