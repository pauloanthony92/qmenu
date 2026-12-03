<script setup lang="ts">
// Pedir reserva: pessoas, dia, hora (só as horas livres desse dia), nome, telemóvel e nota.
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { ui, type Locale } from '../lib/i18n';
import { markExperienced } from '../lib/experience';

const props = defineProps<{ locale: Locale; maxParty: number; daysAhead: number; timezone: string; phone: string | null }>();
const t = ui(props.locale).booking;

const load = <T,>(k: string, fallback: T): T => {
  try {
    const v = localStorage.getItem(k);
    return v ? (JSON.parse(v) as T) : fallback;
  } catch {
    return fallback;
  }
};
const contact = load('qmenu:pickup-contact', { name: '', phone: '' });

const day = (offset: number) => new Intl.DateTimeFormat('en-CA', { timeZone: props.timezone }).format(new Date(Date.now() + offset * 86_400_000));
const minDate = day(0);
const maxDate = day(props.daysAhead);

const form = reactive({ party_size: 2, date: minDate, time: '', name: contact.name, phone: contact.phone, email: '', note: '' });
const slots = ref<string[] | null>(null);
const loadingSlots = ref(false);
const sending = ref(false);
const errors = ref<Record<string, string>>({});

const timeOf = (iso: string) => new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit', timeZone: props.timezone }).format(new Date(iso));
const times = computed(() => (slots.value ?? []).map(timeOf));
const quick = computed(() => [0, 1, 2].map((o) => ({ value: day(o), label: o === 0 ? (props.locale === 'pt' ? 'Hoje' : 'Today') : o === 1 ? (props.locale === 'pt' ? 'Amanhã' : 'Tomorrow') : new Intl.DateTimeFormat(props.locale === 'pt' ? 'pt-PT' : 'en-GB', { weekday: 'short', day: 'numeric', timeZone: props.timezone }).format(new Date(Date.now() + o * 86_400_000)) })));

async function loadSlots() {
  if (!form.date) return;
  loadingSlots.value = true;
  const res = await fetch(`/api/slots?date=${form.date}`).catch(() => null);
  slots.value = res?.ok ? ((await res.json()).slots as string[]) : [];
  loadingSlots.value = false;
  if (!times.value.includes(form.time)) form.time = '';
}
watch(() => form.date, loadSlots);
onMounted(loadSlots);

async function send() {
  errors.value = {};
  sending.value = true;
  try {
    const res = await fetch('/api/reservations', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ ...form, email: form.email || null, note: form.note || null, locale: props.locale }),
    });
    const data = await res.json().catch(() => ({}));
    if (res.status === 201 || res.status === 200) {
      try {
        localStorage.setItem('qmenu:pickup-contact', JSON.stringify({ name: form.name, phone: form.phone }));
        const mine = load<string[]>('qmenu:reservations', []);
        localStorage.setItem('qmenu:reservations', JSON.stringify([data.id, ...mine.filter((x) => x !== data.id)].slice(0, 10)));
      } catch {
        /* navegação privada */
      }
      markExperienced();
      location.href = `/reserva/${data.id}${props.locale !== 'pt' ? `?lang=${props.locale}` : ''}`;
      return;
    }
    if (res.status === 422 && data.errors) {
      errors.value = Object.fromEntries(Object.entries(data.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]]));
      if (errors.value.time) loadSlots();
    } else {
      errors.value = { general: data.message ?? t.error };
    }
  } catch {
    errors.value = { general: t.error };
  } finally {
    sending.value = false;
  }
}
const field = 'min-h-12 w-full rounded-md border-[1.5px] border-border bg-surface px-3 placeholder:text-muted aria-[invalid=true]:border-danger';
</script>

<template>
  <form class="grid gap-6" novalidate @submit.prevent="send">
    <div class="grid gap-2">
      <span id="pessoas-label" class="font-semibold">{{ t.people }}</span>
      <div class="inline-flex items-center gap-4 justify-self-start rounded-full bg-surface p-1 ring-[1.5px] ring-border ring-inset" role="group" aria-labelledby="pessoas-label">
        <button type="button" class="grid size-11 place-items-center rounded-full bg-border disabled:opacity-35" :disabled="form.party_size <= 1" :aria-label="ui(locale).less" @click="form.party_size--">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14" /></svg>
        </button>
        <output class="tnum min-w-20 text-center text-[17px] font-semibold" aria-live="polite">{{ t.peopleN(form.party_size) }}</output>
        <button type="button" class="grid size-11 place-items-center rounded-full bg-primary text-on-primary disabled:opacity-35" :disabled="form.party_size >= maxParty" :aria-label="ui(locale).more" @click="form.party_size++">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
        </button>
      </div>
      <p class="text-[13px] text-muted">{{ t.biggerGroup(maxParty) }}<template v-if="phone">{{ ' ' }}<a :href="`tel:${phone}`" class="font-semibold underline underline-offset-4">{{ phone }}</a></template></p>
      <p v-if="errors.party_size" class="text-[13px] font-medium text-danger">{{ errors.party_size }}</p>
    </div>

    <div class="grid gap-2">
      <label for="dia" class="font-semibold">{{ t.date }}</label>
      <div class="flex flex-wrap gap-2">
        <button v-for="q in quick" :key="q.value" type="button" class="min-h-11 rounded-full px-4 font-semibold ring-[1.5px] ring-inset first-letter:uppercase" :class="form.date === q.value ? 'bg-primary text-on-primary ring-primary-ink' : 'bg-surface ring-border'" :aria-pressed="form.date === q.value" @click="form.date = q.value">{{ q.label }}</button>
      </div>
      <input id="dia" v-model="form.date" type="date" :min="minDate" :max="maxDate" :class="field" :aria-invalid="!!errors.date" />
      <p v-if="errors.date" class="text-[13px] font-medium text-danger">{{ errors.date }}</p>
    </div>

    <fieldset class="grid gap-2">
      <legend class="mb-2 font-semibold">{{ t.time }}</legend>
      <p v-if="loadingSlots" class="text-[13px] text-muted" role="status">{{ t.loadingSlots }}</p>
      <p v-else-if="slots && !slots.length" class="rounded-md bg-accent-soft px-4 py-3 text-accent-text" role="status">{{ t.noSlots }}</p>
      <div v-else class="grid grid-cols-4 gap-2 sm:grid-cols-6">
        <label v-for="h in times" :key="h" class="grid min-h-11 cursor-pointer place-items-center rounded-md bg-surface font-semibold tnum ring-[1.5px] ring-border ring-inset has-[:checked]:bg-primary has-[:checked]:text-on-primary has-[:checked]:ring-primary-ink">
          <input v-model="form.time" type="radio" name="hora" :value="h" class="sr-only" />
          {{ h }}
        </label>
      </div>
      <p v-if="errors.time" class="text-[13px] font-medium text-danger">{{ errors.time }}</p>
    </fieldset>

    <div class="grid gap-4 border-t border-border pt-6">
      <div class="grid gap-1.5">
        <label for="r-nome" class="font-semibold">{{ t.name }}</label>
        <input id="r-nome" v-model="form.name" autocomplete="name" maxlength="80" :class="field" :aria-invalid="!!errors.name" />
        <p v-if="errors.name" class="text-[13px] font-medium text-danger">{{ errors.name }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="r-tel" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">{{ t.phone }} <span class="text-[13px] font-normal text-muted">{{ t.phoneHint }}</span></label>
        <input id="r-tel" v-model="form.phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="912 345 678" :class="[field, 'tnum']" :aria-invalid="!!errors.phone" />
        <p v-if="errors.phone" class="text-[13px] font-medium text-danger">{{ errors.phone }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="r-email" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">{{ t.email }} <span class="text-[13px] font-normal text-muted">{{ t.emailHint }}</span></label>
        <input id="r-email" v-model.trim="form.email" type="email" inputmode="email" autocomplete="email" maxlength="120" placeholder="nome@exemplo.pt" :class="field" :aria-invalid="!!errors.email" />
        <p v-if="errors.email" class="text-[13px] font-medium text-danger">{{ errors.email }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="r-nota" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">{{ t.note }} <span class="text-[13px] font-normal text-muted">{{ t.optional }}</span></label>
        <textarea id="r-nota" v-model="form.note" rows="3" maxlength="300" :placeholder="t.notePlaceholder" class="w-full resize-y rounded-md border-[1.5px] border-border bg-surface p-3 placeholder:text-muted"></textarea>
        <p v-if="errors.note" class="text-[13px] font-medium text-danger">{{ errors.note }}</p>
      </div>
    </div>

    <p v-if="errors.general || errors.reservation" class="rounded-md bg-danger-soft px-4 py-3 font-medium text-danger" role="alert">{{ errors.general || errors.reservation }}</p>

    <button type="submit" data-reserve class="min-h-14 w-full rounded-md bg-primary px-5 font-semibold text-on-primary disabled:opacity-60" :disabled="sending || !form.time">
      {{ sending ? t.sending : form.time ? `${t.send} · ${t.peopleN(form.party_size)}, ${form.time}` : t.send }}
    </button>
  </form>
</template>
