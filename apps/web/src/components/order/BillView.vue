<script setup lang="ts">
// "A conta": dividir, gorjeta, NIF, método, pagamento (Stripe ou simulado), espera e recibo.
// O valor é sempre calculado pelo Laravel; aqui só se mostra e se escolhe.
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { money, tr, ui, type Locale } from '../../lib/i18n';
import { markExperienced } from '../../lib/experience';

type Unit = { key: string; name: Record<string, string>; price_cents: number; paid: boolean; reserved: boolean };
type Bill = {
  id: string; table: string; open: boolean; total_cents: number; paid_cents: number; remaining_cents: number; available_cents: number;
  units: Unit[]; split: { equal: boolean; items: boolean }; tip_percentages: number[]; methods: ('mbway' | 'card' | 'wallet')[]; waiter: boolean; online: boolean;
};
type PaymentState = {
  id: string; status: 'pending' | 'awaiting_staff' | 'succeeded' | 'failed' | 'cancelled'; method: 'mbway' | 'card' | 'wallet' | 'cash' | 'terminal'; amount_cents: number; tip_cents: number;
  failure_reason: string | null; nif: string | null; paid_at: string | null; remaining_cents: number;
  invoice: { status: 'not_requested' | 'pending' | 'issued' | 'failed'; number: string | null; atcud: string | null; url: string | null; simulated?: boolean };
};
type Gateway = { provider: 'stripe'; publishable_key: string; account: string } | { provider: 'fake' };

const props = defineProps<{ sessionId: string; locale: Locale; googleReviewUrl?: string | null; restaurantName?: string }>();
const emit = defineEmits<{ close: [] }>();
const t = ui(props.locale);
const b = t.bill;
const fmt = (c: number) => money(c, props.locale);

const bill = ref<Bill | null>(null);
const loadError = ref('');
async function load() {
  const res = await fetch(`/api/sessions/${props.sessionId}/bill`).catch(() => null);
  if (!res?.ok) {
    loadError.value = b.error;
    return;
  }
  bill.value = await res.json();
  if (!bill.value!.split.items && form.mode === 'items') form.mode = 'all';
  // Sem pagamentos online (ex.: Stripe por ligar), só resta pagar ao empregado.
  if (!bill.value!.online) bill.value!.methods = [];
  if (form.method !== 'waiter' && !bill.value!.methods.includes(form.method as never)) form.method = bill.value!.methods[0] ?? 'waiter';
}

// ---------- Formulário
const form = reactive({ mode: 'all' as 'all' | 'equal' | 'items', parts: 2, units: [] as string[], tip: 0 as number | 'other', tipOther: '', nif: '', email: '', method: 'mbway' as string });
const errors = ref<Record<string, string>>({});

const nifOk = (n: string) => {
  if (!/^(?:[1235689]\d{8}|45\d{7}|7\d{8})$/.test(n)) return false;
  let s = 0;
  for (let i = 0; i < 8; i++) s += Number(n[i]) * (9 - i);
  const c = 11 - (s % 11);
  return (c >= 10 ? 0 : c) === Number(n[8]);
};
const base = computed(() => {
  const x = bill.value;
  if (!x) return 0;
  if (form.mode === 'equal') return Math.min(x.available_cents, Math.ceil(x.total_cents / form.parts));
  if (form.mode === 'items') return x.units.filter((u) => form.units.includes(u.key) && !u.paid && !u.reserved).reduce((a, u) => a + u.price_cents, 0);
  return x.available_cents;
});
const tipCents = computed(() => {
  if (form.method === 'waiter') return 0; // ao empregado, a gorjeta é dada à mesa
  if (form.tip === 'other') {
    const v = parseFloat(form.tipOther.replace(',', '.'));
    return Number.isFinite(v) && v > 0 ? Math.min(Math.round(v * 100), base.value) : 0;
  }
  return Math.round((base.value * form.tip) / 100);
});
const methodName = (m: string) => (b.methods as Record<string, readonly string[]>)[m]?.[0] ?? m;

// ---------- Pagamento
const phase = ref<'form' | 'card' | 'waiting' | 'failed' | 'done'>('form');
const payment = ref<PaymentState | null>(null);
const gateway = ref<Gateway | null>(null);
const failure = ref('');
const busy = ref(false);
const deadline = ref(0);
const now = ref(Date.now());
let poll: ReturnType<typeof setInterval> | undefined;
let clock: ReturnType<typeof setInterval> | undefined;
const cardBox = ref<HTMLElement | null>(null);
let stripe: { confirmPayment: (o: unknown) => Promise<{ error?: { message?: string } }> } | null = null;
let elements: unknown = null;

// Pagar ao empregado (dinheiro ou terminal): avisa a sala e espera que confirme.
const outside = ref<'cash' | 'terminal'>('cash');
const isOutside = (m: string) => m === 'cash' || m === 'terminal';
async function startOutside() {
  if (form.mode === 'items' && !base.value) {
    errors.value.units = b.chooseItem;
    return;
  }
  busy.value = true;
  try {
    const res = await fetch(`/api/sessions/${props.sessionId}/outside`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ mode: form.mode, parts: form.mode === 'equal' ? form.parts : undefined, units: form.mode === 'items' ? form.units : undefined, method: outside.value }),
    });
    const data = await res.json().catch(() => ({}));
    if (res.status !== 201) {
      errors.value = data.errors ? Object.fromEntries(Object.entries(data.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]])) : { general: data.message ?? b.error };
      await load();
      return;
    }
    payment.value = data as PaymentState;
    phase.value = 'waiting';
    deadline.value = Number.POSITIVE_INFINITY; // espera o tempo que o empregado precisar
    clearInterval(poll);
    poll = setInterval(refresh, 3000);
  } catch {
    errors.value = { general: b.error };
  } finally {
    busy.value = false;
  }
}

async function start() {
  errors.value = {};
  if (form.method === 'waiter') {
    await startOutside();
    return;
  }
  if (form.nif && !nifOk(form.nif)) errors.value.nif = b.nifInvalid;
  if (form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) errors.value.email = b.emailInvalid;
  if (form.mode === 'items' && !base.value) errors.value.units = b.chooseItem;
  if (Object.keys(errors.value).length) return;

  busy.value = true;
  try {
    const res = await fetch(`/api/sessions/${props.sessionId}/payments`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        mode: form.mode,
        parts: form.mode === 'equal' ? form.parts : undefined,
        units: form.mode === 'items' ? form.units : undefined,
        tip_cents: tipCents.value,
        nif: form.nif || null,
        email: form.email || null,
        method: form.method,
      }),
    });
    const data = await res.json().catch(() => ({}));
    if (res.status !== 201) {
      errors.value = data.errors ? Object.fromEntries(Object.entries(data.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]])) : { general: data.message ?? b.error };
      await load();
      return;
    }
    payment.value = { id: data.id, status: 'pending', method: form.method as PaymentState['method'], amount_cents: data.amount_cents, tip_cents: data.tip_cents, failure_reason: null, nif: form.nif || null, paid_at: null, remaining_cents: 0, invoice: { status: 'not_requested', number: null, atcud: null, url: null } };
    gateway.value = data.gateway;
    if (data.gateway.provider === 'stripe') await mountStripe(data.gateway, data.client_secret);
    else beginWaiting();
  } catch {
    errors.value = { general: b.error };
  } finally {
    busy.value = false;
  }
}

// Stripe Payment Element: recolhe o telemóvel (MB WAY) ou o cartão, na conta do restaurante.
async function mountStripe(g: { publishable_key: string; account: string }, clientSecret: string) {
  const w = window as unknown as { Stripe?: (k: string, o: unknown) => typeof stripe & { elements: (o: unknown) => { create: (t: string) => { mount: (el: HTMLElement) => void } } } };
  if (!w.Stripe) {
    await new Promise<void>((resolve, reject) => {
      const s = document.createElement('script');
      s.src = 'https://js.stripe.com/v3';
      s.onload = () => resolve();
      s.onerror = () => reject(new Error('stripe'));
      document.head.appendChild(s);
    });
  }
  const instance = w.Stripe!(g.publishable_key, { stripeAccount: g.account, locale: props.locale });
  stripe = instance;
  const els = instance.elements({ clientSecret, appearance: { theme: 'stripe', variables: { colorPrimary: getComputedStyle(document.documentElement).getPropertyValue('--qm-primary').trim() || '#173F35', borderRadius: '10px' } } });
  elements = els;
  phase.value = 'card';
  await new Promise((r) => requestAnimationFrame(r));
  els.create('payment').mount(cardBox.value!);
}
async function confirmStripe() {
  if (!stripe) return;
  busy.value = true;
  const { error } = await stripe.confirmPayment({ elements, redirect: 'if_required', confirmParams: { return_url: location.href } });
  busy.value = false;
  if (error) {
    failure.value = error.message ?? b.failedText;
    phase.value = 'failed';
    return;
  }
  beginWaiting();
}

function beginWaiting() {
  phase.value = 'waiting';
  deadline.value = Date.now() + 4 * 60_000;
  clearInterval(poll);
  poll = setInterval(refresh, 3000);
}
async function refresh() {
  if (!payment.value) return;
  const res = await fetch(`/api/payments/${payment.value.id}`).catch(() => null);
  if (!res?.ok) return;
  const p = (await res.json()) as PaymentState;
  payment.value = p;
  if (p.status === 'succeeded') {
    phase.value = 'done';
    markExperienced();
    // Continua a perguntar até a fatura sair (ou falhar).
    if (p.invoice.status === 'issued' || p.invoice.status === 'failed') clearInterval(poll);
  } else if (p.status === 'failed' || p.status === 'cancelled') {
    failure.value = p.failure_reason ?? b.failedText;
    phase.value = 'failed';
    clearInterval(poll);
  } else if (Date.now() > deadline.value && phase.value === 'waiting') {
    failure.value = b.timeout;
    phase.value = 'failed';
    clearInterval(poll);
  }
}
async function simulate(result: 'succeeded' | 'failed') {
  if (!payment.value) return;
  await fetch(`/api/payments/${payment.value.id}/simulate`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ result }) });
  await refresh();
}
async function again() {
  phase.value = 'form';
  payment.value = null;
  failure.value = '';
  await load();
}

const clockText = computed(() => {
  const s = Math.max(0, Math.round((deadline.value - now.value) / 1000));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
});
watch(() => form.mode, () => (errors.value = {}));
onMounted(() => {
  load();
  clock = setInterval(() => (now.value = Date.now()), 1000);
});
onBeforeUnmount(() => {
  clearInterval(poll);
  clearInterval(clock);
});
</script>

<template>
  <section class="screen-in fixed inset-0 z-30 overflow-y-auto bg-bg pb-44" aria-labelledby="conta-titulo">
    <div class="mx-auto max-w-[560px] px-4 pb-36">
      <div class="sticky top-0 z-10 -mx-4 flex items-center justify-between gap-2 border-b border-border bg-bg py-3 pr-2 pl-1">
        <h2 id="conta-titulo" class="display flex items-center gap-1 text-xl font-semibold">
          <button type="button" class="grid size-11 place-items-center" :aria-label="b.back" :disabled="phase === 'waiting'" @click="phase === 'card' ? again() : emit('close')">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
          </button>
          {{ b.title }}
        </h2>
        <span v-if="bill" class="label rounded-full bg-accent px-3 py-2 text-on-accent">{{ t.table }} {{ bill.table }}</span>
      </div>

      <p v-if="loadError" class="mt-6 rounded-md bg-danger-soft px-4 py-3 text-danger" role="alert">{{ loadError }}</p>

      <!-- Formulário da conta -->
      <template v-if="bill && phase === 'form'">
        <div class="grid gap-3 border-b border-border py-5">
          <h3 class="flex justify-between font-semibold">{{ b.tableTotal }} <span class="label text-muted">{{ b.vat }}</span></h3>
          <div class="grid gap-2.5 rounded-lg bg-surface p-4 ring-1 ring-border ring-inset">
            <div v-for="u in bill.units" :key="u.key" class="flex justify-between gap-3" :class="u.paid && 'text-muted line-through'">
              <span>{{ tr(u.name as never, locale) }}</span><span class="tnum">{{ fmt(u.price_cents) }}</span>
            </div>
            <div class="flex justify-between border-t border-border pt-2.5 font-semibold"><span>{{ t.total }}</span><span class="tnum">{{ fmt(bill.total_cents) }}</span></div>
            <template v-if="bill.paid_cents">
              <div class="flex justify-between text-[13px] text-muted"><span>{{ b.paid }}</span><span class="tnum">−{{ fmt(bill.paid_cents) }}</span></div>
              <div class="flex justify-between font-semibold"><span>{{ b.remaining }}</span><span class="tnum">{{ fmt(bill.remaining_cents) }}</span></div>
            </template>
          </div>
        </div>

        <p v-if="!bill.remaining_cents" class="mt-5 rounded-md bg-success-soft px-4 py-3 text-success" role="status">{{ b.paidAll }}</p>
        <p v-else-if="!bill.online && !bill.waiter" class="mt-5 rounded-md bg-accent-soft px-4 py-3" role="status">{{ b.offline }}</p>

        <template v-else>
          <div v-if="bill.split.equal || bill.split.items" class="grid gap-3 border-b border-border py-5">
            <h3 class="font-semibold">{{ b.how }}</h3>
            <div class="grid grid-cols-3 gap-1 rounded-xl bg-border p-1" role="group" :aria-label="b.how">
              <button type="button" class="rounded-lg px-1 py-2.5 text-sm font-semibold aria-pressed:bg-surface aria-pressed:shadow" :aria-pressed="form.mode === 'all'" @click="form.mode = 'all'">{{ b.all }}</button>
              <button type="button" class="rounded-lg px-1 py-2.5 text-sm font-semibold disabled:opacity-40 aria-pressed:bg-surface aria-pressed:shadow" :disabled="!bill.split.equal" :aria-pressed="form.mode === 'equal'" @click="form.mode = 'equal'">{{ b.equal }}</button>
              <button type="button" class="rounded-lg px-1 py-2.5 text-sm font-semibold disabled:opacity-40 aria-pressed:bg-surface aria-pressed:shadow" :disabled="!bill.split.items" :aria-pressed="form.mode === 'items'" @click="form.mode = 'items'">{{ b.items }}</button>
            </div>
            <template v-if="form.mode === 'equal'">
              <div class="flex items-center justify-between gap-3">
                <span>{{ b.splitBy }}</span>
                <div class="inline-flex items-center gap-3 rounded-full bg-surface p-1 ring-[1.5px] ring-border ring-inset" role="group" :aria-label="b.splitBy">
                  <button type="button" class="grid size-9 place-items-center rounded-full bg-border disabled:opacity-35" :disabled="form.parts <= 2" :aria-label="t.less" @click="form.parts--">−</button>
                  <output class="tnum min-w-5 text-center font-semibold">{{ form.parts }}</output>
                  <button type="button" class="grid size-9 place-items-center rounded-full bg-primary text-on-primary disabled:opacity-35" :disabled="form.parts >= 12" :aria-label="t.more" @click="form.parts++">+</button>
                </div>
              </div>
              <p class="text-[13px] text-muted">{{ b.eachPart(fmt(Math.ceil(bill.total_cents / form.parts))) }}</p>
            </template>
            <div v-if="form.mode === 'items'" class="grid gap-2">
              <label v-for="u in bill.units" :key="u.key" class="grid cursor-pointer grid-cols-[22px_1fr_auto] items-center gap-3 rounded-md bg-surface px-4 py-3 ring-1 ring-border ring-inset has-[:checked]:ring-2 has-[:checked]:ring-primary-ink" :class="(u.paid || u.reserved) && 'cursor-default opacity-50'">
                <input v-model="form.units" type="checkbox" :value="u.key" :disabled="u.paid || u.reserved" class="size-5 accent-[var(--qm-primary)]" />
                <span>{{ tr(u.name as never, locale) }}<template v-if="u.paid"> · {{ b.itemPaid }}</template><template v-else-if="u.reserved"> · {{ b.itemReserved }}</template></span>
                <span class="tnum">{{ fmt(u.price_cents) }}</span>
              </label>
              <p v-if="errors.units" class="text-[13px] font-medium text-danger">{{ errors.units }}</p>
            </div>
            <p v-if="errors.mode" class="text-[13px] font-medium text-danger">{{ errors.mode }}</p>
          </div>

          <div v-if="bill.tip_percentages.length && form.method !== 'waiter'" class="grid gap-3 border-b border-border py-5">
            <h3 class="flex justify-between font-semibold">{{ b.tip }} <span class="label text-muted">{{ t.optional }}</span></h3>
            <div class="grid grid-cols-4 gap-2" role="group" :aria-label="b.tip">
              <button type="button" class="rounded-md bg-surface px-1 py-3 font-semibold ring-1 ring-border ring-inset aria-pressed:ring-2 aria-pressed:ring-primary-ink" :aria-pressed="form.tip === 0" @click="form.tip = 0">{{ b.tipNone }}</button>
              <button v-for="p in bill.tip_percentages" :key="p" type="button" class="rounded-md bg-surface px-1 py-3 font-semibold ring-1 ring-border ring-inset aria-pressed:ring-2 aria-pressed:ring-primary-ink" :aria-pressed="form.tip === p" @click="form.tip = p">{{ p }}%</button>
              <button type="button" class="rounded-md bg-surface px-1 py-3 font-semibold ring-1 ring-border ring-inset aria-pressed:ring-2 aria-pressed:ring-primary-ink" :aria-pressed="form.tip === 'other'" @click="form.tip = 'other'">{{ b.tipOther }}</button>
            </div>
            <div v-if="form.tip === 'other'" class="grid gap-1.5">
              <label for="gorjeta" class="font-semibold">{{ b.tipValue }}</label>
              <input id="gorjeta" v-model="form.tipOther" inputmode="decimal" placeholder="0,00" class="tnum min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3" />
            </div>
            <p class="text-[13px] text-muted">{{ b.tipNote }}</p>
          </div>

          <div v-if="form.method !== 'waiter'" class="grid gap-3 border-b border-border py-5">
            <h3 class="flex justify-between font-semibold">{{ b.invoice }} <span class="label text-muted">{{ t.optional }}</span></h3>
            <div class="grid gap-1.5">
              <label for="nif" class="flex justify-between gap-2 font-semibold">{{ b.nif }} <small class="font-normal text-muted">{{ b.nifHint }}</small></label>
              <input id="nif" v-model="form.nif" inputmode="numeric" maxlength="9" autocomplete="off" placeholder="9 dígitos" :aria-invalid="!!errors.nif" aria-describedby="nif-erro" class="tnum min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3 aria-[invalid=true]:border-danger" @input="form.nif = form.nif.replace(/\D/g, '')" />
              <p v-if="errors.nif" id="nif-erro" class="text-[13px] font-medium text-danger">{{ errors.nif }}</p>
            </div>
            <div class="grid gap-1.5">
              <label for="email" class="font-semibold">{{ b.email }}</label>
              <input id="email" v-model.trim="form.email" type="email" inputmode="email" autocomplete="email" placeholder="nome@exemplo.pt" :aria-invalid="!!errors.email" aria-describedby="email-erro" class="min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3 aria-[invalid=true]:border-danger" />
              <p v-if="errors.email" id="email-erro" class="text-[13px] font-medium text-danger">{{ errors.email }}</p>
            </div>
          </div>

          <fieldset class="grid gap-2 py-5">
            <legend class="mb-3 font-semibold">{{ b.method }}</legend>
            <label v-for="m in [...bill.methods, ...(bill.waiter ? ['waiter'] : [])]" :key="m" class="grid cursor-pointer grid-cols-[22px_1fr] items-center gap-3 rounded-md bg-surface px-4 py-3.5 ring-1 ring-border ring-inset has-[:checked]:ring-2 has-[:checked]:ring-primary-ink">
              <input v-model="form.method" type="radio" name="metodo" :value="m" class="size-5 accent-[var(--qm-primary)]" />
              <span class="grid"><b>{{ (b.methods as Record<string, readonly string[]>)[m][0] }}</b><small class="text-[13px] text-muted">{{ (b.methods as Record<string, readonly string[]>)[m][1] }}</small></span>
            </label>
            <p v-if="errors.method" class="text-[13px] font-medium text-danger">{{ errors.method }}</p>
          </fieldset>

          <fieldset v-if="form.method === 'waiter'" class="grid gap-2 pb-5" data-outside>
            <legend class="mb-3 font-semibold">{{ b.outsideHow }}</legend>
            <div class="grid grid-cols-2 gap-2">
              <label v-for="m in ['cash', 'terminal'] as const" :key="m" class="grid cursor-pointer grid-cols-[22px_1fr] items-center gap-3 rounded-md bg-surface px-4 py-3.5 ring-1 ring-border ring-inset has-[:checked]:ring-2 has-[:checked]:ring-primary-ink">
                <input v-model="outside" type="radio" name="fora" :value="m" class="size-5 accent-[var(--qm-primary)]" />
                <b>{{ methodName(m) }}</b>
              </label>
            </div>
          </fieldset>

          <div class="grid gap-2 py-2">
            <div class="flex justify-between"><span>{{ b.value }}</span><span class="tnum">{{ fmt(base) }}</span></div>
            <div v-if="form.method !== 'waiter'" class="flex justify-between"><span>{{ b.tip }}</span><span class="tnum">{{ fmt(tipCents) }}</span></div>
            <div class="flex justify-between text-xl font-bold"><span>{{ b.toPay }}</span><span class="tnum">{{ fmt(base + tipCents) }}</span></div>
          </div>
          <p v-if="errors.general || errors.session" class="mt-3 rounded-md bg-danger-soft px-4 py-3 font-medium text-danger" role="alert">{{ errors.general || errors.session }}</p>
          <p v-if="failure && form.method === 'waiter'" class="mt-3 rounded-md bg-accent-soft px-4 py-3" role="status">{{ failure }}</p>

          <div class="fixed inset-x-4 bottom-[calc(76px+env(safe-area-inset-bottom))] z-30 mx-auto max-w-[528px]">
            <button type="button" class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary shadow-lg disabled:opacity-50" :disabled="busy || (form.method !== 'waiter' && base <= 0)" @click="start">
              {{ form.method === 'waiter' ? b.payWaiter(fmt(base)) : b.pay(fmt(base + tipCents)) }}
            </button>
          </div>
        </template>
      </template>

      <!-- Formulário do Stripe (MB WAY ou cartão) -->
      <div v-show="phase === 'card'" class="grid gap-4 py-6">
        <h3 class="display text-2xl font-semibold">{{ b.cardTitle }}</h3>
        <div ref="cardBox" class="min-h-32"></div>
        <button type="button" class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary disabled:opacity-50" :disabled="busy" @click="confirmStripe">
          {{ payment ? b.confirm(fmt(payment.amount_cents + payment.tip_cents)) : '' }}
        </button>
      </div>

      <!-- À espera da confirmação -->
      <div v-if="phase === 'waiting' && payment" class="grid justify-items-center gap-3 py-12 text-center">
        <span class="label text-accent-text">{{ methodName(payment.method) }}</span>
        <h3 class="display text-[30px] leading-tight font-semibold text-balance">{{ isOutside(payment.method) ? b.waitStaff : payment.method === 'mbway' ? b.waitTitle : b.waitCard }}</h3>
        <p v-if="isOutside(payment.method)" class="text-muted" data-waiting-staff>{{ b.waitStaffText(fmt(payment.amount_cents), methodName(payment.method)) }}</p>
        <span v-if="payment.method === 'mbway'" class="display tnum text-[56px] leading-none font-semibold" style="font-variation-settings: 'wdth' 85">{{ clockText }}</span>
        <p v-if="!isOutside(payment.method)" class="text-[13px] text-muted">{{ b.waitText(fmt(payment.amount_cents + payment.tip_cents)) }}</p>
        <div v-if="gateway?.provider === 'fake'" class="mt-4 grid w-full gap-2">
          <button type="button" class="rounded-md border border-dashed border-border p-2.5 font-mono text-xs text-muted" @click="simulate('succeeded')">{{ b.simulateOk }}</button>
          <button type="button" class="rounded-md border border-dashed border-border p-2.5 font-mono text-xs text-muted" @click="simulate('failed')">{{ b.simulateFail }}</button>
        </div>
      </div>

      <!-- Falhou -->
      <div v-if="phase === 'failed'" class="grid justify-items-center gap-3 py-12 text-center">
        <span class="grid size-[72px] place-items-center rounded-full bg-danger-soft text-danger" aria-hidden="true">
          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18" /></svg>
        </span>
        <h3 class="display text-[30px] font-semibold">{{ b.failedTitle }}</h3>
        <p class="text-muted">{{ failure }} {{ b.failedText }}</p>
        <button type="button" class="mt-3 w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary" @click="again">{{ b.retry }}</button>
      </div>

      <!-- Pago -->
      <div v-if="phase === 'done' && payment" class="grid gap-4 py-8">
        <div class="grid justify-items-center gap-3 text-center">
          <span class="grid size-[72px] place-items-center rounded-full bg-success-soft text-success" aria-hidden="true">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l5 5L19 7" /></svg>
          </span>
          <h3 class="display text-[30px] font-semibold">{{ b.doneTitle }}</h3>
          <p class="text-muted">{{ b.done(fmt(payment.amount_cents + payment.tip_cents), methodName(payment.method)) }}</p>
        </div>
        <p class="rounded-md px-4 py-3" :class="payment.remaining_cents ? 'bg-accent-soft' : 'bg-success-soft text-success'" role="status">
          {{ payment.remaining_cents ? b.stillMissing(fmt(payment.remaining_cents)) : b.paidAll }}
        </p>
        <div v-if="googleReviewUrl" data-review class="grid gap-2 rounded-lg bg-surface p-4 ring-1 ring-border ring-inset">
          <div class="flex gap-1" aria-hidden="true">
            <svg v-for="i in 5" :key="i" width="20" height="20" viewBox="0 0 24 24" fill="#E9B44C"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z" /></svg>
          </div>
          <h4 class="text-[17px] font-bold">{{ b.reviewTitle }}</h4>
          <p class="text-muted">{{ b.reviewText(restaurantName || '') }}</p>
          <a :href="googleReviewUrl" target="_blank" rel="noopener" class="mt-1 grid min-h-12 place-items-center rounded-md bg-primary px-5 font-semibold text-on-primary">{{ b.reviewButton }}</a>
        </div>
        <div class="grid gap-2 rounded-lg bg-surface p-4 ring-1 ring-border ring-inset">
          <span class="label text-accent-text">{{ b.receipt }}</span>
          <template v-if="payment.invoice.status === 'issued'">
            <div class="flex justify-between gap-3"><span class="text-[13px] text-muted">{{ b.number }}</span><span class="font-mono text-[13px]">{{ payment.invoice.number }}</span></div>
            <div v-if="payment.invoice.atcud" class="flex justify-between gap-3"><span class="text-[13px] text-muted">{{ b.atcud }}</span><span class="font-mono text-[13px] break-all">{{ payment.invoice.atcud }}</span></div>
          </template>
          <div class="flex justify-between gap-3"><span class="text-[13px] text-muted">{{ b.customerNif }}</span><span class="font-mono text-[13px]">{{ payment.nif || b.finalConsumer }}</span></div>
          <div class="flex justify-between gap-3"><span class="text-[13px] text-muted">{{ b.totalVat }}</span><span class="font-mono text-[13px]">{{ fmt(payment.amount_cents) }}</span></div>
          <div v-if="payment.tip_cents" class="flex justify-between gap-3"><span class="text-[13px] text-muted">{{ b.tip }}</span><span class="font-mono text-[13px]">{{ fmt(payment.tip_cents) }}</span></div>
          <p class="text-[13px] text-muted">
            {{ isOutside(payment.method) ? b.invoiceFromRestaurant : payment.invoice.status === 'issued' ? (payment.invoice.simulated ? b.simulatedInvoice : b.issuedBy) : payment.invoice.status === 'failed' ? b.issueFailed : b.issuing }}
          </p>
          <a v-if="payment.invoice.url" :href="payment.invoice.url" target="_blank" rel="noopener" class="font-semibold underline">{{ b.openInvoice }}</a>
        </div>
        <button v-if="payment.remaining_cents" type="button" class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary" @click="again">{{ b.payAnother }}</button>
        <button type="button" class="w-full rounded-md bg-surface px-5 py-4 font-semibold ring-[1.5px] ring-border ring-inset" @click="emit('close')">{{ t.back }}</button>
      </div>
    </div>
  </section>
</template>
