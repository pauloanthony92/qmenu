<script setup lang="ts">
// "As suas reservas": as reservas pedidas neste telemóvel (guardadas ao enviar), com o estado atual.
import { onMounted, ref } from 'vue';
import { ui, type Locale } from '../lib/i18n';

type Reservation = { id: string; status: 'pending' | 'confirmed' | 'declined' | 'cancelled'; party_size: number; date: string; time: string };

const props = defineProps<{ locale: Locale }>();
const t = ui(props.locale).booking;
const list = ref<Reservation[]>([]);

const TONE: Record<Reservation['status'], string> = {
  pending: 'bg-accent-soft text-accent-text',
  confirmed: 'bg-success-soft text-success',
  declined: 'bg-danger-soft text-danger',
  cancelled: 'bg-border text-muted',
};
const when = (r: Reservation) =>
  `${new Intl.DateTimeFormat(props.locale === 'pt' ? 'pt-PT' : 'en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(`${r.date}T12:00:00Z`))}, ${r.time}`;
const href = (id: string) => `/reserva/${id}${props.locale !== 'pt' ? `?lang=${props.locale}` : ''}`;

onMounted(async () => {
  let ids: string[] = [];
  try {
    ids = JSON.parse(localStorage.getItem('qmenu:reservations') || '[]');
  } catch {
    return;
  }
  const found = await Promise.all(
    ids.slice(0, 10).map(async (id) => {
      const res = await fetch(`/api/reservations/${id}`).catch(() => null);
      return res?.ok ? ((await res.json()) as Reservation) : null;
    }),
  );
  // Primeiro as que ainda vão acontecer; as mais antigas e as canceladas por último.
  const today = new Date().toISOString().slice(0, 10);
  list.value = (found.filter(Boolean) as Reservation[]).sort((a, b) => {
    const pa = a.date < today || a.status === 'cancelled' || a.status === 'declined' ? 1 : 0;
    const pb = b.date < today || b.status === 'cancelled' || b.status === 'declined' ? 1 : 0;
    return pa - pb || `${a.date}${a.time}`.localeCompare(`${b.date}${b.time}`);
  });
});
</script>

<template>
  <section v-if="list.length" class="grid gap-2" aria-labelledby="minhas-reservas">
    <h2 id="minhas-reservas" class="display text-[20px] font-semibold">{{ t.mine }}</h2>
    <a v-for="r in list" :key="r.id" :href="href(r.id)" data-press class="flex items-center justify-between gap-3 rounded-lg bg-surface p-4 ring-1 ring-border ring-inset">
      <span class="grid min-w-0">
        <b class="font-semibold first-letter:uppercase">{{ when(r) }}</b>
        <span class="text-[13px] text-muted">{{ t.peopleN(r.party_size) }}</span>
      </span>
      <span class="label flex-none rounded-full px-2.5 py-1" :class="TONE[r.status]">{{ t.short[r.status] }}</span>
    </a>
  </section>
</template>
