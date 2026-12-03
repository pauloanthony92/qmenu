<script setup lang="ts">
// Carrinho, envio do pedido e estado em tempo real. Ilha Vue sobre o menu renderizado pelo Astro.
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import type { Dish } from '../../lib/site';
import { ALLERGENS, money, TAGS, tr, ui, type Locale } from '../../lib/i18n';
import BillView from './BillView.vue';
import OrderPay from './OrderPay.vue';
import { markExperienced } from '../../lib/experience';

type Status = 'awaiting_payment' | 'pending' | 'received' | 'preparing' | 'ready' | 'served' | 'cancelled';
type Line = { key: string; dishId: number; optionIds: number[]; note: string; quantity: number };
type PlacedOrder = { id: string; number: number; status: Status; rejection_reason?: string | null; total_cents: number; session_id: string | null; placed_at?: string; pickup?: { at: string | null; name: string | null; pay_online: boolean; paid: boolean } | null; items: { name: Record<string, string>; quantity: number; line_total_cents: number }[] };

const props = defineProps<{
  dishes: Dish[];
  locale: Locale;
  mode: 'mesa' | 'balcao' | 'encomenda';
  /** Encomendas: pagamento online ao encomendar e métodos aceites. */
  payOnline?: boolean;
  paymentMethods?: string[];
  table: { label: string; token: string } | null;
  /** Conta aberta da mesa (de quem já pediu noutro telemóvel). */
  tableSessionId?: string | null;
  enabled: boolean;
  storageKey: string;
  reverb: { key: string; host: string; port: number; scheme: string } | null;
  /** Link do restaurante no Google Maps: depois de pagar, pede uma avaliação. */
  googleReviewUrl?: string | null;
  restaurantName?: string;
}>();

const t = ui(props.locale);
const byId = new Map(props.dishes.map((d) => [d.id, d]));
const fmt = (c: number) => money(c, props.locale);

// ---------- Estado guardado no telemóvel (sobrevive a recarregar a página)
const load = <T,>(k: string, fallback: T): T => {
  try {
    const v = localStorage.getItem(k);
    return v ? (JSON.parse(v) as T) : fallback;
  } catch {
    return fallback;
  }
};
const save = (k: string, v: unknown) => {
  try {
    localStorage.setItem(k, JSON.stringify(v));
  } catch {
    /* navegação privada: o carrinho vive só nesta página */
  }
};
// Cada visita começa limpa: à mesa, os pedidos guardados pertencem a uma conta; se essa conta já fechou
// (a mesa tem outra conta ou nenhuma), são de uma visita anterior. Ao balcão, guardam-se 12 horas.
(function forgetPreviousVisit() {
  const stored = load<PlacedOrder[]>(`${props.storageKey}:orders`, []);
  if (!stored.length) return;
  if (props.mode === 'mesa') {
    if (stored.some((o) => o.session_id && o.session_id !== (props.tableSessionId ?? null))) {
      save(`${props.storageKey}:orders`, []);
      save(`${props.storageKey}:cart`, []);
    }
  } else {
    const limit = Date.now() - 12 * 3600_000;
    save(`${props.storageKey}:orders`, stored.filter((o) => o.placed_at && Date.parse(o.placed_at) >= limit));
  }
})();
const cart = ref<Line[]>(load(`${props.storageKey}:cart`, []).filter((l: Line) => byId.has(l.dishId)));
const orders = ref<PlacedOrder[]>(load(`${props.storageKey}:orders`, []));
watch(cart, (v) => save(`${props.storageKey}:cart`, v), { deep: true });
watch(orders, (v) => save(`${props.storageKey}:orders`, v), { deep: true });

// ---------- Preços (só para mostrar; o Laravel recalcula ao receber)
const extraOf = (d: Dish, ids: number[]) =>
  d.option_groups.flatMap((g) => g.options).filter((o) => ids.includes(o.id)).reduce((a, o) => a + o.extra_cents, 0);
const lineTotal = (l: Line) => {
  const d = byId.get(l.dishId);
  return d ? (d.price_cents + extraOf(d, l.optionIds)) * l.quantity : 0;
};
const cartCount = computed(() => cart.value.reduce((a, l) => a + l.quantity, 0));
const cartTotal = computed(() => cart.value.reduce((a, l) => a + lineTotal(l), 0));
const optionNames = (l: Line) => {
  const d = byId.get(l.dishId);
  return d ? d.option_groups.flatMap((g) => g.options).filter((o) => l.optionIds.includes(o.id)).map((o) => tr(o.name, props.locale)) : [];
};

// ---------- Vistas
const view = ref<'menu' | 'cart' | 'status' | 'bill' | 'pay'>('menu');
const takeaway = props.mode === 'encomenda';

// ---------- Encomenda: nome, telemóvel (lembrados neste telemóvel) e hora para levantar hoje
const pickup = reactive(load('qmenu:pickup-contact', { name: '', phone: '' }) as { name: string; phone: string; at?: string });
pickup.at = '';
watch(() => [pickup.name, pickup.phone], () => save('qmenu:pickup-contact', { name: pickup.name, phone: pickup.phone }));
const slots = ref<string[] | null>(null);
const timeOf = (iso: string | null | undefined) =>
  iso ? new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Lisbon' }).format(new Date(iso)) : '';
async function loadSlots() {
  const res = await fetch('/api/slots').catch(() => null);
  slots.value = res?.ok ? ((await res.json()).slots as string[]) : [];
  if (pickup.at && !slots.value.includes(pickup.at)) pickup.at = '';
  if (!pickup.at && slots.value.length) pickup.at = slots.value[0];
}
const toast = ref('');
let toastTimer: ReturnType<typeof setTimeout> | undefined;
const say = (msg: string) => {
  toast.value = msg;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => (toast.value = ''), 2800);
};

// ---------- Folha do prato
const sheet = ref<HTMLDialogElement | null>(null);
const current = ref<Dish | null>(null);
const draft = reactive({ quantity: 1, note: '', choice: {} as Record<number, number> });
const draftPrice = computed(() => (current.value ? (current.value.price_cents + extraOf(current.value, Object.values(draft.choice))) * draft.quantity : 0));
const missingGroup = computed(() => current.value?.option_groups.find((g) => g.required && !draft.choice[g.id]) ?? null);

function openDish(id: number) {
  const d = byId.get(id);
  if (!d) return;
  current.value = d;
  draft.quantity = 1;
  draft.note = '';
  draft.choice = Object.fromEntries(d.option_groups.filter((g) => g.required && g.options[0]).map((g) => [g.id, g.options[0].id]));
  sheet.value?.showModal();
}
function addToCart() {
  const d = current.value;
  if (!d || missingGroup.value) return;
  const optionIds = Object.values(draft.choice).sort((a, b) => a - b);
  const note = draft.note.trim().slice(0, 140);
  const key = `${d.id}|${optionIds.join(',')}|${note}`;
  const existing = cart.value.find((l) => l.key === key);
  if (existing) existing.quantity = Math.min(20, existing.quantity + draft.quantity);
  else cart.value.push({ key, dishId: d.id, optionIds, note, quantity: draft.quantity });
  sheet.value?.close();
  say(t.added(tr(d.name, props.locale)));
}
function changeQty(l: Line, delta: number) {
  l.quantity = Math.min(20, l.quantity + delta);
  if (l.quantity <= 0) cart.value = cart.value.filter((x) => x !== l);
}

// ---------- Envio
const sending = ref(false);
const errors = ref<string[]>([]);
async function send() {
  if (sending.value || !cart.value.length) return;
  errors.value = [];
  if (takeaway) {
    if (pickup.name.trim().length < 2) errors.value.push(t.takeaway.name + ': ' + t.takeaway.namePlaceholder.toLowerCase());
    if (pickup.phone.replace(/\D/g, '').length < 9) errors.value.push(t.takeaway.phone + ': ' + t.takeaway.phoneHint.toLowerCase());
    if (!pickup.at) errors.value.push(t.takeaway.time);
    if (errors.value.length) return;
  }
  sending.value = true;
  try {
    const res = await fetch('/api/orders', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        table: props.table,
        locale: props.locale,
        pickup: takeaway ? { name: pickup.name.trim(), phone: pickup.phone.trim(), at: pickup.at } : undefined,
        items: cart.value.map((l) => ({ dish_id: l.dishId, quantity: l.quantity, option_ids: l.optionIds, note: l.note || null })),
      }),
    });
    const data = await res.json().catch(() => ({}));
    if (res.status === 201) {
      orders.value = [...orders.value, data as PlacedOrder];
      cart.value = [];
      subscribe(data.id);
      if (takeaway && data.status === 'awaiting_payment') {
        view.value = 'pay';
      } else {
        view.value = 'status';
        if (takeaway) markExperienced();
        say(props.mode === 'mesa' ? t.sent : takeaway ? t.takeaway.sent(data.number, timeOf(data.pickup?.at)) : t.sentCounter(data.number));
      }
    } else if (res.status === 422 && data.errors) {
      errors.value = Object.values(data.errors as Record<string, string[]>).flat();
      if (takeaway && data.errors['pickup.at']) loadSlots();
    } else {
      errors.value = [data.message ?? t.sendError];
    }
  } catch {
    errors.value = [t.sendError];
  } finally {
    sending.value = false;
  }
}

// ---------- Estado em tempo real (Reverb), com consulta periódica como reserva
const latest = computed(() => orders.value[orders.value.length - 1] ?? null);
const active = computed(() => orders.value.filter((o) => o.status !== 'served' && o.status !== 'cancelled'));
const steps = computed(() =>
  takeaway
    ? (['received', 'preparing', 'ready', 'served'] as const).map((s) => [s, s === 'ready' ? t.takeaway.ready : s === 'served' ? t.takeaway.served : t.status[s]] as const)
    : props.mode === 'mesa'
    ? (['pending', 'received', 'preparing', 'ready', 'served'] as const).filter((s) => s !== 'pending' || orders.value.some((o) => o.status === 'pending') || latest.value?.status === 'pending').map((s) => [s, t.status[s]] as const)
    : (['received', 'preparing', 'ready'] as const).map((s) => [s, s === 'ready' ? t.status.readyCounter : t.status[s]] as const),
);
const stepIndex = (s: Status) => steps.value.findIndex(([k]) => k === s);
const sessionId = computed(() => [...orders.value].reverse().find((o) => o.session_id)?.session_id ?? props.tableSessionId ?? null);
const tableTotal = computed(() => orders.value.filter((o) => o.status !== 'cancelled').reduce((a, o) => a + o.total_cents, 0));

let echo: { channel: (n: string) => { listen: (e: string, cb: (p: { id: string; status: Status }) => void) => void }; leave: (n: string) => void } | null = null;
const subscribed = new Set<string>();
function setStatus(id: string, status: Status, reason?: string | null) {
  const o = orders.value.find((x) => x.id === id);
  if (!o) return;
  o.status = status;
  if (reason !== undefined) o.rejection_reason = reason;
  // Primeira experiência completa: pedido servido ou levantado. A partir daqui pode convidar a instalar.
  if (status === 'served' || (status === 'ready' && props.mode !== 'mesa')) markExperienced();
  // Recusado pelo balcão: o motivo vem na consulta do pedido.
  if (status === 'cancelled' && reason === undefined) fetchOne(id);
}
async function fetchOne(id: string) {
  const res = await fetch(`/api/orders/${id}`).catch(() => null);
  if (res?.ok) {
    const data = (await res.json()) as PlacedOrder;
    const o = orders.value.find((x) => x.id === id);
    if (o && data.pickup) o.pickup = data.pickup;
    setStatus(id, data.status, data.rejection_reason ?? null);
  }
}
function subscribe(id: string) {
  if (!echo || subscribed.has(id)) return;
  subscribed.add(id);
  echo.channel(`orders.${id}`).listen('.order.status', (p) => setStatus(p.id, p.status));
}
async function refresh() {
  for (const o of active.value) {
    const res = await fetch(`/api/orders/${o.id}`).catch(() => null);
    if (res?.ok) {
      const data = (await res.json()) as PlacedOrder;
      setStatus(o.id, data.status, data.rejection_reason ?? null);
    }
  }
}
let poll: ReturnType<typeof setInterval> | undefined;

onMounted(async () => {
  // O menu passa a abrir a folha interativa em vez da folha só de leitura.
  document.body.dataset.ordering = props.enabled ? 'on' : 'off';
  document.addEventListener('click', onMenuClick);

  if (props.reverb) {
    try {
      const [{ default: Echo }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')]);
      (window as unknown as { Pusher: unknown }).Pusher = Pusher;
      const tls = props.reverb.scheme === 'https';
      echo = new Echo({
        broadcaster: 'reverb',
        key: props.reverb.key,
        wsHost: props.reverb.host,
        wsPort: props.reverb.port,
        wssPort: props.reverb.port,
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'],
      }) as unknown as typeof echo;
      active.value.forEach((o) => subscribe(o.id));
    } catch {
      echo = null;
    }
  }
  if (takeaway) loadSlots();
  refresh();
  poll = setInterval(() => active.value.length && refresh(), echo ? 60_000 : 15_000);
});
onBeforeUnmount(() => {
  document.removeEventListener('click', onMenuClick);
  clearInterval(poll);
});

function onMenuClick(e: MouseEvent) {
  if (!props.enabled) return;
  const trigger = (e.target as HTMLElement).closest<HTMLElement>('[data-open]');
  if (!trigger) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  openDish(Number(trigger.dataset.open!.replace('prato-', '')));
}

// ---------- Chamar empregado (só à mesa). Espera 2 minutos entre chamadas, mesmo depois de recarregar.
const waiterKey = `${props.storageKey}:waiter`;
const waiterConfirm = ref(false);
const waiterSending = ref(false);
const nowTick = ref(Date.now());
const waiterUntil = ref<number>(Number(load(waiterKey, 0)) || 0);
const waiterWaiting = computed(() => nowTick.value < waiterUntil.value);
setInterval(() => (nowTick.value = Date.now()), 5000);
async function callWaiter() {
  if (!props.table || waiterSending.value) return;
  waiterSending.value = true;
  try {
    const res = await fetch('/api/tables/call', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ label: props.table.label, token: props.table.token }),
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(body?.message);
    say(body?.already ? t.waiter.already : t.waiter.sent);
    waiterUntil.value = Date.now() + 2 * 60_000;
    nowTick.value = Date.now();
    try {
      localStorage.setItem(waiterKey, JSON.stringify(waiterUntil.value));
    } catch {}
  } catch {
    say(t.waiter.error);
  } finally {
    waiterSending.value = false;
    waiterConfirm.value = false;
  }
}
async function onPaid() {
  const o = latest.value;
  if (o) await fetchOne(o.id);
  view.value = 'status';
  markExperienced();
  if (o) say(t.takeaway.sent(o.number, timeOf(o.pickup?.at)));
}
function goMenu() {
  view.value = 'menu';
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
function goOrder() {
  view.value = cart.value.length || !orders.value.length ? 'cart' : 'status';
}

// Com um ecrã por cima (pedido, estado, conta), o menu por baixo não faz scroll.
watch(view, (v) => {
  document.body.style.overflow = v === 'menu' ? '' : 'hidden';
});
</script>

<template>
  <!-- Com itens no carrinho: atalho para o pedido, por cima do menu inferior -->
  <div v-if="view === 'menu' && enabled && cart.length" class="float-in fixed inset-x-4 bottom-[calc(76px+env(safe-area-inset-bottom))] z-20 mx-auto max-w-[560px]">
    <button type="button" class="flex w-full items-center justify-between gap-3 rounded-lg bg-primary p-4 font-semibold text-on-primary shadow-lg" @click="view = 'cart'">
      <span class="flex items-center gap-2"><span class="tnum grid size-7 place-items-center rounded-full bg-on-primary text-sm text-primary">{{ cartCount }}</span>{{ t.viewOrder }}</span>
      <span class="tnum">{{ fmt(cartTotal) }}</span>
    </button>
  </div>

  <!-- Menu inferior: Menu · Pedido · Conta · Empregado (ao balcão, só Menu e Pedido) -->
  <nav
    v-if="enabled"
    data-bottom-nav
    :aria-label="t.nav.label"
    class="fixed inset-x-3 bottom-[max(10px,env(safe-area-inset-bottom))] z-40 mx-auto max-w-[536px] rounded-full bg-black/85 text-white shadow-[0_10px_30px_rgba(0,0,0,0.25)] ring-1 ring-white/10 backdrop-blur-md"
  >
    <div class="mx-auto grid max-w-[560px]" :class="mode === 'mesa' ? 'grid-cols-4' : 'grid-cols-2'">
      <button type="button" data-nav="menu" class="flex min-h-[56px] flex-col items-center justify-center gap-0.5 text-[12px] font-semibold" :class="view === 'menu' ? 'text-white' : 'text-white/55'" :aria-current="view === 'menu' ? 'page' : undefined" @click="goMenu">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10" /></svg>
        {{ t.nav.menu }}
      </button>
      <button type="button" data-nav="pedido" class="relative flex min-h-[56px] flex-col items-center justify-center gap-0.5 text-[12px] font-semibold" :class="view === 'cart' || view === 'status' ? 'text-white' : 'text-white/55'" :aria-current="view === 'cart' || view === 'status' ? 'page' : undefined" @click="goOrder">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l-1 13H7z" /><path d="M9 7a3 3 0 0 1 6 0" /></svg>
        {{ t.nav.order }}
        <span v-if="cartCount" data-count class="tnum absolute top-1.5 left-1/2 ml-2 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[11px] leading-5 text-on-accent">{{ cartCount }}</span>
      </button>
      <template v-if="mode === 'mesa'">
        <button type="button" data-nav="conta" class="flex min-h-[56px] flex-col items-center justify-center gap-0.5 text-[12px] font-semibold disabled:opacity-40" :class="view === 'bill' ? 'text-white' : 'text-white/55'" :disabled="!sessionId" :aria-current="view === 'bill' ? 'page' : undefined" @click="view = 'bill'">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z" /><path d="M9 8h6M9 12h6" /></svg>
          {{ t.nav.bill }}
        </button>
        <button type="button" data-nav="empregado" class="flex min-h-[56px] flex-col items-center justify-center gap-0.5 text-[12px] font-semibold text-white/55 disabled:opacity-40" :disabled="waiterWaiting || waiterSending" @click="waiterConfirm = true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" /><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" /></svg>
          {{ t.nav.waiter }}
        </button>
      </template>
    </div>
  </nav>

  <!-- Confirmar a chamada ao empregado -->
  <div v-if="waiterConfirm" class="fixed inset-0 z-50 grid items-end bg-black/40" @click.self="waiterConfirm = false">
    <section role="dialog" aria-modal="true" aria-labelledby="empregado-titulo" class="float-in mx-auto grid w-full max-w-[560px] gap-3 rounded-t-[20px] bg-surface p-5 pb-[max(20px,env(safe-area-inset-bottom))] ring-1 ring-border">
      <h2 id="empregado-titulo" class="display text-[22px] font-semibold">{{ t.waiter.confirmTitle(table?.label ?? '') }}</h2>
      <p class="text-muted">{{ t.waiter.confirmText }}</p>
      <button type="button" data-waiter-confirm class="min-h-12 rounded-md bg-primary px-5 font-semibold text-on-primary disabled:opacity-60" :disabled="waiterSending" @click="callWaiter">{{ t.waiter.confirm }}</button>
      <button type="button" class="min-h-11 font-semibold text-muted" @click="waiterConfirm = false">{{ t.waiter.cancel }}</button>
    </section>
  </div>

  <!-- O seu pedido -->
  <section v-if="view === 'cart'" class="screen-in fixed inset-0 z-30 overflow-y-auto bg-bg pb-44" aria-labelledby="carrinho-titulo">
    <div class="mx-auto max-w-[560px]">
      <div class="sticky top-0 flex items-center justify-between gap-2 border-b border-border bg-bg py-3 pr-2 pl-1">
        <h2 id="carrinho-titulo" class="display flex items-center gap-1 text-xl font-semibold">
          <button type="button" class="grid size-11 place-items-center" :aria-label="t.back" @click="view = 'menu'">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
          </button>
          {{ t.yourOrder }}
        </h2>
        <span class="label rounded-full bg-accent px-3 py-2 text-on-accent">{{ table ? `${t.table} ${table.label}` : takeaway ? t.takeaway.badge : t.counter }}</span>
      </div>
      <div class="px-4 pb-32">
        <div v-if="!cart.length" class="grid justify-items-center gap-3 px-4 py-16 text-center">
          <b class="display text-[22px] font-semibold">{{ t.emptyTitle }}</b>
          <p class="text-[13px] text-muted">{{ t.emptyText }}</p>
          <button type="button" class="rounded-md bg-primary px-5 py-4 font-semibold text-on-primary" @click="view = 'menu'">{{ t.back }}</button>
        </div>
        <template v-else>
          <ul>
            <li v-for="l in cart" :key="l.key" class="grid gap-3 border-b border-border py-4">
              <div class="grid grid-cols-[1fr_auto] gap-3">
                <div class="grid min-w-0 gap-0.5">
                  <b class="font-semibold">{{ tr(byId.get(l.dishId)!.name, locale) }}</b>
                  <span v-if="optionNames(l).length || l.note" class="text-[13px] break-words text-muted">{{ [...optionNames(l), l.note].filter(Boolean).join(' · ') }}</span>
                </div>
                <span class="tnum text-[17px] font-semibold">{{ fmt(lineTotal(l)) }}</span>
              </div>
              <div class="inline-flex items-center gap-3 justify-self-start rounded-full bg-surface p-1 ring-[1.5px] ring-border ring-inset" role="group" :aria-label="t.quantity">
                <button type="button" class="grid size-9 place-items-center rounded-full bg-border" :aria-label="l.quantity === 1 ? t.remove : t.less" @click="changeQty(l, -1)">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path :d="l.quantity === 1 ? 'M6 6l12 12M18 6L6 18' : 'M5 12h14'" /></svg>
                </button>
                <output class="tnum min-w-5 text-center font-semibold">{{ l.quantity }}</output>
                <button type="button" class="grid size-9 place-items-center rounded-full bg-primary text-on-primary disabled:opacity-35" :disabled="l.quantity >= 20" :aria-label="t.more" @click="changeQty(l, 1)">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                </button>
              </div>
            </li>
          </ul>
          <button type="button" class="py-3 font-semibold" @click="view = 'menu'">+ {{ t.addMore }}</button>
          <fieldset v-if="takeaway" class="grid gap-4 border-t border-border pt-5">
            <legend class="display mb-1 text-xl font-semibold">{{ t.takeaway.pickupTitle }}</legend>
            <div class="grid gap-1.5">
              <label for="lev-hora" class="font-semibold">{{ t.takeaway.time }} · {{ t.takeaway.today }}</label>
              <select v-if="slots?.length" id="lev-hora" v-model="pickup.at" class="min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3 tnum">
                <option v-for="s in slots" :key="s" :value="s">{{ timeOf(s) }}</option>
              </select>
              <p v-else-if="slots" class="rounded-md bg-accent-soft px-4 py-3 text-accent-text" role="status">{{ t.takeaway.noSlots }}</p>
            </div>
            <div class="grid gap-1.5">
              <label for="lev-nome" class="font-semibold">{{ t.takeaway.name }}</label>
              <input id="lev-nome" v-model="pickup.name" autocomplete="name" maxlength="80" :placeholder="t.takeaway.namePlaceholder" class="min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3 placeholder:text-muted" />
            </div>
            <div class="grid gap-1.5">
              <label for="lev-tel" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">{{ t.takeaway.phone }} <span class="text-[13px] font-normal text-muted">{{ t.takeaway.phoneHint }}</span></label>
              <input id="lev-tel" v-model="pickup.phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="912 345 678" class="min-h-12 rounded-md border-[1.5px] border-border bg-surface px-3 tnum placeholder:text-muted" />
            </div>
          </fieldset>
          <div class="grid gap-2 py-5">
            <div class="flex justify-between text-[17px] font-semibold"><span>{{ t.total }}</span><span class="tnum">{{ fmt(cartTotal) }}</span></div>
            <p class="text-[13px] text-muted">{{ mode === 'mesa' ? t.payLater : takeaway ? (payOnline ? t.takeaway.payOnline : t.takeaway.payPickup) : t.payCounter }}</p>
          </div>
          <ul v-if="errors.length" class="grid gap-1 rounded-md bg-danger-soft px-4 py-3 font-medium text-danger" role="alert">
            <li v-for="e in errors" :key="e">{{ e }}</li>
          </ul>
        </template>
      </div>
      <div v-if="cart.length" class="fixed inset-x-4 bottom-[calc(76px+env(safe-area-inset-bottom))] z-30 mx-auto max-w-[528px]">
        <button type="button" data-send class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary shadow-lg disabled:opacity-60" :disabled="sending || (takeaway && slots !== null && !slots.length)" @click="send">
          {{ sending ? t.sending : `${mode === 'mesa' ? t.sendKitchen : takeaway ? (payOnline ? t.takeaway.sendPay : t.takeaway.send) : t.sendCounter} · ${fmt(cartTotal)}` }}
        </button>
      </div>
    </div>
  </section>

  <!-- Estado do pedido -->
  <section v-if="view === 'status' && latest" class="screen-in fixed inset-0 z-30 overflow-y-auto bg-bg pb-24" aria-labelledby="estado-titulo">
    <div class="mx-auto max-w-[560px] px-4 pb-16">
      <div class="sticky top-0 -mx-4 flex items-center justify-between gap-2 border-b border-border bg-bg py-3 pr-2 pl-1">
        <span class="display flex items-center gap-1 text-xl font-semibold">
          <button type="button" class="grid size-11 place-items-center" :aria-label="t.back" @click="view = 'menu'">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>
          </button>
          {{ t.orderStatus }}
        </span>
        <span class="label rounded-full bg-accent px-3 py-2 text-on-accent">{{ table ? `${t.table} ${table.label}` : takeaway ? t.takeaway.badge : t.counter }}</span>
      </div>

      <div v-if="mode !== 'mesa'" class="mt-5 grid justify-items-center gap-1 rounded-lg bg-primary p-5 text-on-primary">
        <span class="label">{{ t.orderNumber }}</span>
        <span class="display tnum text-[64px] leading-none font-semibold" style="font-variation-settings: 'wdth' 85">{{ latest.number }}</span>
        <span class="label">{{ takeaway && latest.pickup?.at ? t.takeaway.at(timeOf(latest.pickup.at)) : t.showAtCounter }}</span>
      </div>

      <div class="grid gap-1.5 pt-6 pb-2">
        <span class="label text-accent-text">{{ t.orderStatus }} · {{ t.live }}</span>
        <h2 id="estado-titulo" class="display text-[34px] leading-[1.05] font-semibold" aria-live="polite">
          {{ latest.status === 'cancelled' ? t.status.cancelled[0] : latest.status === 'awaiting_payment' ? t.takeaway.awaiting[0] : steps[Math.max(0, stepIndex(latest.status))][1][0] }}
        </h2>
      </div>

      <div v-if="latest.status === 'awaiting_payment'" class="grid gap-3 py-4">
        <p class="text-muted">{{ t.takeaway.awaiting[1] }}</p>
        <button type="button" class="w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary" @click="view = 'pay'">{{ t.bill.pay(fmt(latest.total_cents)) }}</button>
      </div>
      <ol v-else-if="latest.status !== 'cancelled'" class="grid py-4">
        <li v-for="([key, label], i) in steps" :key="key" class="relative grid grid-cols-[28px_1fr] gap-3 pb-5">
          <span v-if="i < steps.length - 1" class="absolute top-[30px] bottom-0.5 left-[13px] w-0.5" :class="i < stepIndex(latest.status) ? 'bg-success' : 'bg-border'"></span>
          <span
            class="grid size-7 place-items-center rounded-full"
            :class="i < stepIndex(latest.status) || (latest.status === 'served' && i === stepIndex(latest.status)) ? 'bg-success-soft text-success' : i === stepIndex(latest.status) ? 'bg-accent' : 'ring-2 ring-border ring-inset'"
          >
            <svg v-if="i < stepIndex(latest.status) || latest.status === 'served'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l5 5L19 7" /></svg>
            <span v-else-if="i === stepIndex(latest.status)" class="size-2.5 rounded-full bg-on-accent"></span>
          </span>
          <div>
            <b :class="i > stepIndex(latest.status) ? 'font-semibold text-muted' : 'font-semibold'">{{ label[0] }}</b>
            <span v-if="i <= stepIndex(latest.status)" class="block text-[13px] text-muted">{{ label[1] }}</span>
          </div>
        </li>
      </ol>
      <p v-else class="rounded-md bg-danger-soft px-4 py-3 text-danger" role="status">
        {{ latest.rejection_reason ? t.status.rejected(latest.rejection_reason) : t.status.cancelled[1] }}
      </p>

      <div class="grid gap-2.5 rounded-lg bg-surface p-4 ring-1 ring-border ring-inset">
        <template v-for="o in takeaway ? [latest] : orders" :key="o.id">
          <div v-for="(it, i) in o.items" :key="`${o.id}-${i}`" class="flex justify-between gap-3" :class="o.status === 'cancelled' && 'text-muted line-through'">
            <span>{{ it.quantity }}× {{ it.name[locale] || it.name.pt }}</span>
            <span class="tnum">{{ fmt(it.line_total_cents) }}</span>
          </div>
        </template>
        <div class="flex justify-between border-t border-border pt-2.5 font-semibold">
          <span>{{ mode === 'mesa' ? t.tableTotal : takeaway ? (latest.pickup?.paid ? t.takeaway.paidOnline : t.takeaway.payAtPickup) : t.toPayCounter }}</span><span class="tnum">{{ fmt(takeaway ? latest.total_cents : tableTotal) }}</span>
        </div>
      </div>
      <button v-if="mode === 'mesa' && sessionId" type="button" class="mt-5 w-full rounded-md bg-primary px-5 py-4 font-semibold text-on-primary" @click="view = 'bill'">{{ t.bill.askBill }}</button>
      <button type="button" class="mt-3 w-full rounded-md bg-surface px-5 py-4 font-semibold ring-[1.5px] ring-border ring-inset" @click="view = 'menu'">{{ t.orderMore }}</button>
    </div>
  </section>

  <OrderPay v-if="view === 'pay' && latest" :order-id="latest.id" :total-cents="latest.total_cents" :locale="locale" :methods="paymentMethods ?? []" @paid="onPaid" @close="view = 'status'" />

  <BillView v-if="view === 'bill' && sessionId" :session-id="sessionId" :locale="locale" :google-review-url="googleReviewUrl ?? null" :restaurant-name="restaurantName ?? ''" @close="view = orders.length ? 'status' : 'menu'" />

  <!-- Folha interativa do prato -->
  <dialog ref="sheet" class="sheet" :aria-labelledby="current ? 'folha-titulo' : undefined" @click="(e) => e.target === sheet && sheet?.close()">
    <form v-if="current" class="grid max-h-[inherit] grid-rows-[1fr_auto]" @submit.prevent="addToCart">
      <div class="relative grid gap-5 overflow-y-auto pb-5">
        <img v-if="current.photo" :src="current.photo.url" alt="" class="h-56 w-full object-cover" />
        <div v-else class="h-12"></div>
        <button type="button" class="absolute top-3 right-3 grid size-11 place-items-center rounded-full bg-surface shadow" :aria-label="t.close" @click="sheet?.close()">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
        <div class="grid gap-2 px-4">
          <span v-if="current.sold_out" class="label justify-self-start rounded-full bg-danger-soft px-2 py-1 text-danger">{{ t.soldOut }}</span>
          <span v-else-if="current.tag" class="label justify-self-start rounded-full bg-accent-soft px-2 py-1 text-accent-text">{{ TAGS[current.tag][locale] }}</span>
          <h2 id="folha-titulo" class="display pr-12 text-[28px] leading-tight font-semibold">{{ tr(current.name, locale) }}</h2>
          <p v-if="current.description" class="text-muted">{{ tr(current.description, locale) }}</p>
          <p class="tnum text-[17px] font-semibold">{{ fmt(current.price_cents) }}</p>
        </div>
        <div class="grid gap-2.5 px-4">
          <p class="flex justify-between font-semibold">{{ t.allergens }} <span class="label text-muted">{{ t.allergensLaw }}</span></p>
          <ul v-if="current.allergens.length" class="flex flex-wrap gap-2">
            <li v-for="a in current.allergens" :key="a" class="rounded-full bg-surface px-3 py-1 text-[13px] ring-1 ring-border ring-inset">{{ ALLERGENS[a][locale] }}</li>
          </ul>
          <p v-else class="text-[13px] text-muted">{{ t.noAllergens }}</p>
        </div>
        <fieldset v-for="g in current.option_groups" v-show="!current.sold_out" :key="g.id" class="grid gap-2.5 px-4">
          <legend class="mb-2.5 flex w-full justify-between font-semibold">{{ tr(g.name, locale) }} <span class="label text-muted">{{ g.required ? t.required : t.optional }}</span></legend>
          <label v-for="o in g.options" :key="o.id" class="grid cursor-pointer grid-cols-[22px_1fr_auto] items-center gap-3 rounded-md bg-surface px-4 py-3 ring-1 ring-border ring-inset has-[:checked]:ring-2 has-[:checked]:ring-primary">
            <input v-model="draft.choice[g.id]" type="radio" :name="`g${g.id}`" :value="o.id" :required="g.required" class="size-5 accent-[var(--qm-primary)]" />
            <span>{{ tr(o.name, locale) }}</span>
            <small class="tnum text-[13px] text-muted">{{ o.extra_cents ? `+${fmt(o.extra_cents)}` : t.included }}</small>
          </label>
        </fieldset>
        <div v-if="!current.sold_out" class="grid gap-2 px-4">
          <label for="nota" class="flex justify-between font-semibold">{{ mode === 'mesa' ? t.noteKitchen : t.noteCounter }} <span class="label text-muted">{{ t.optional }}</span></label>
          <textarea id="nota" v-model="draft.note" maxlength="140" rows="3" :placeholder="t.notePlaceholder" class="w-full resize-y rounded-md border-[1.5px] border-border bg-surface p-3 placeholder:text-muted"></textarea>
        </div>
      </div>
      <div class="flex items-center gap-3 border-t border-border bg-bg px-4 pt-3 pb-[calc(20px+env(safe-area-inset-bottom))]">
        <template v-if="!current.sold_out">
          <div class="inline-flex flex-none items-center gap-3 rounded-full bg-surface p-1 ring-[1.5px] ring-border ring-inset" role="group" :aria-label="t.quantity">
            <button type="button" class="grid size-9 place-items-center rounded-full bg-border disabled:opacity-35" :disabled="draft.quantity <= 1" :aria-label="t.less" @click="draft.quantity--">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14" /></svg>
            </button>
            <output class="tnum min-w-5 text-center font-semibold" aria-live="polite">{{ draft.quantity }}</output>
            <button type="button" class="grid size-9 place-items-center rounded-full bg-primary text-on-primary disabled:opacity-35" :disabled="draft.quantity >= 20" :aria-label="t.more" @click="draft.quantity++">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
            </button>
          </div>
          <button type="submit" class="flex-1 rounded-md bg-primary px-4 py-4 font-semibold text-on-primary">{{ t.add(fmt(draftPrice)) }}</button>
        </template>
        <p v-else class="flex-1 text-[13px] text-muted">{{ t.soldOut }}</p>
      </div>
    </form>
  </dialog>

  <div v-if="toast" class="toast-in fixed inset-x-4 bottom-[calc(150px+env(safe-area-inset-bottom))] z-50 mx-auto max-w-[528px] rounded-md bg-text px-4 py-3.5 font-medium text-bg shadow-lg" role="status">{{ toast }}</div>
</template>
