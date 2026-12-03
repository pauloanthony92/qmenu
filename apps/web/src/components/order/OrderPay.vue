<script setup lang="ts">
// Pagar online uma encomenda: método, NIF opcional, Stripe (ou simulação) e espera pela confirmação.
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { money, ui, type Locale } from '../../lib/i18n';

const props = defineProps<{ orderId: string; totalCents: number; locale: Locale; methods: string[] }>();
const emit = defineEmits<{ paid: []; close: [] }>();

const t = ui(props.locale);
const b = t.bill;
const fmt = (c: number) => money(c, props.locale);
const methods = computed(() => props.methods.filter((m) => ['mbway', 'card', 'wallet'].includes(m)));

const form = reactive({ method: methods.value[0] ?? 'card', nif: '' });
const phase = ref<'form' | 'card' | 'waiting' | 'failed'>('form');
const busy = ref(false);
const error = ref('');
const failure = ref('');
const gateway = ref<{ provider: 'stripe' | 'fake' } | null>(null);
const paymentId = ref<string | null>(null);
const cardBox = ref<HTMLElement | null>(null);
let stripe: { confirmPayment: (o: unknown) => Promise<{ error?: { message?: string } }> } | null = null;
let elements: unknown = null;
let poll: ReturnType<typeof setInterval> | undefined;
let deadline = 0;

const nifOk = (n: string) => /^\d{9}$/.test(n);

async function start() {
  error.value = '';
  if (form.nif && !nifOk(form.nif)) {
    error.value = b.nifInvalid;
    return;
  }
  busy.value = true;
  try {
    const res = await fetch(`/api/orders/${props.orderId}/payments`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ method: form.method, nif: form.nif || null }),
    });
    const data = await res.json().catch(() => ({}));
    if (res.status !== 201) {
      error.value = data.errors ? (Object.values(data.errors as Record<string, string[]>)[0]?.[0] ?? b.error) : (data.message ?? b.error);
      return;
    }
    paymentId.value = data.id;
    gateway.value = data.gateway;
    if (data.gateway.provider === 'stripe') await mountStripe(data.gateway, data.client_secret);
    else beginWaiting();
  } catch {
    error.value = b.error;
  } finally {
    busy.value = false;
  }
}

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
  const { error: e } = await stripe.confirmPayment({ elements, redirect: 'if_required', confirmParams: { return_url: location.href } });
  busy.value = false;
  if (e) {
    failure.value = e.message ?? b.failedText;
    phase.value = 'failed';
    return;
  }
  beginWaiting();
}
function beginWaiting() {
  phase.value = 'waiting';
  deadline = Date.now() + 4 * 60_000;
  clearInterval(poll);
  poll = setInterval(refresh, 3000);
}
async function refresh() {
  if (!paymentId.value) return;
  const res = await fetch(`/api/payments/${paymentId.value}`).catch(() => null);
  if (!res?.ok) return;
  const p = (await res.json()) as { status: string; failure_reason: string | null };
  if (p.status === 'succeeded') {
    clearInterval(poll);
    emit('paid');
  } else if (p.status === 'failed' || p.status === 'cancelled' || Date.now() > deadline) {
    clearInterval(poll);
    failure.value = p.status === 'pending' ? b.timeout : (p.failure_reason ?? b.failedText);
    phase.value = 'failed';
  }
}
async function simulate(result: 'succeeded' | 'failed') {
  if (!paymentId.value) return;
  await fetch(`/api/payments/${paymentId.value}/simulate`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ result }) });
  await refresh();
}
function again() {
  phase.value = 'form';
  paymentId.value = null;
  failure.value = '';
}
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
  <section class="screen-in fixed inset-0 z-30 overflow-y-auto bg-bg pb-44" aria-labelledby="pagar-titulo">
    <div class="mx-auto max-w-[560px] px-4">
      <div class="sticky top-0 -mx-4 flex items-center gap-1 border-b border-border bg-bg py-3 pr-2 pl-1">
        <button type="button" class="grid size-11 place-items-center" :aria-label="t.back" @click="emit('close')">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
        </button>
        <h2 id="pagar-titulo" class="display text-xl font-semibold">{{ t.takeaway.payTitle }}</h2>
      </div>

      <template v-if="phase === 'form'">
        <p class="pt-5 text-muted">{{ t.takeaway.payText }}</p>
        <fieldset class="grid gap-2 py-5">
          <legend class="mb-3 font-semibold">{{ b.method }}</legend>
          <label v-for="m in methods" :key="m" class="grid cursor-pointer grid-cols-[22px_1fr] items-center gap-3 rounded-md bg-surface px-4 py-3.5 ring-1 ring-border ring-inset has-[:checked]:ring-2 has-[:checked]:ring-primary-ink">
            <input v-model="form.method" type="radio" name="metodo-encomenda" :value="m" class="size-5 accent-[var(--qm-primary)]" />
            <span class="grid"><b>{{ (b.methods as Record<string, readonly string[]>)[m][0] }}</b><small class="text-[13px] text-muted">{{ (b.methods as Record<string, readonly string[]>)[m][1] }}</small></span>
          </label>
        </fieldset>
        <div class="grid gap-1.5 pb-5">
          <label for="nif-encomenda" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">{{ b.nif }} <span class="text-[13px] font-normal text-muted">{{ b.nifHint }}</span></label>
          <input id="nif-encomenda" v-model.trim="form.nif" inputmode="numeric" maxlength="9" autocomplete="off" class="min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3 tnum" />
        </div>
        <div class="flex justify-between text-xl font-bold"><span>{{ b.toPay }}</span><span class="tnum">{{ fmt(totalCents) }}</span></div>
        <p v-if="error" class="mt-4 rounded-md bg-danger-soft px-4 py-3 font-medium text-danger" role="alert">{{ error }}</p>
        <div class="fixed inset-x-4 bottom-[calc(76px+env(safe-area-inset-bottom))] z-30 mx-auto max-w-[528px]">
          <button type="button" data-pay-order class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary shadow-lg disabled:opacity-50" :disabled="busy || !methods.length" @click="start">{{ b.pay(fmt(totalCents)) }}</button>
        </div>
      </template>

      <div v-show="phase === 'card'" class="grid gap-4 py-6">
        <h3 class="display text-2xl font-semibold">{{ b.cardTitle }}</h3>
        <div ref="cardBox" class="min-h-32"></div>
        <button type="button" class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary disabled:opacity-50" :disabled="busy" @click="confirmStripe">{{ b.confirm(fmt(totalCents)) }}</button>
      </div>

      <div v-if="phase === 'waiting'" class="grid justify-items-center gap-3 py-12 text-center">
        <h3 class="display text-[30px] leading-tight font-semibold text-balance">{{ form.method === 'mbway' ? b.waitTitle : b.waitCard }}</h3>
        <p class="text-[13px] text-muted">{{ b.waitText(fmt(totalCents)) }}</p>
        <div v-if="gateway?.provider === 'fake'" class="mt-4 grid w-full gap-2">
          <button type="button" data-simulate-ok class="rounded-md border border-dashed border-border p-2.5 font-mono text-xs text-muted" @click="simulate('succeeded')">{{ b.simulateOk }}</button>
          <button type="button" class="rounded-md border border-dashed border-border p-2.5 font-mono text-xs text-muted" @click="simulate('failed')">{{ b.simulateFail }}</button>
        </div>
      </div>

      <div v-if="phase === 'failed'" class="grid justify-items-center gap-3 py-12 text-center">
        <h3 class="display text-[30px] font-semibold">{{ b.failedTitle }}</h3>
        <p class="text-muted">{{ failure }} {{ b.failedText }}</p>
        <button type="button" class="mt-3 w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary" @click="again">{{ b.retry }}</button>
      </div>
    </div>
  </section>
</template>
