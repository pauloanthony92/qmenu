<script setup lang="ts">
// Pedido opcional do WhatsApp para promoções, quando o cliente lê o QR da mesa.
// Aparece por baixo, sem bloquear o menu, e só uma vez por telemóvel (aceite ou recusado).
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ui, type Locale } from '../lib/i18n';

const props = defineProps<{ restaurant: string; table: { label: string; token: string }; locale: Locale; storageKey: string }>();
const t = ui(props.locale).wa;

const open = ref(false);
const done = ref(false);
const sending = ref(false);
const error = ref('');
const country = ref('+351');
const number = ref('');
const consent = ref(false);
const canSend = computed(() => consent.value && number.value.replace(/\D/g, '').length >= 6 && !sending.value);

function remember(value: 'accepted' | 'dismissed') {
  try {
    localStorage.setItem(props.storageKey, value);
  } catch {}
}

onMounted(() => {
  let seen: string | null = null;
  try {
    seen = localStorage.getItem(props.storageKey);
  } catch {}
  if (!seen) setTimeout(() => (open.value = true), 700);
});

function dismiss() {
  remember(done.value ? 'accepted' : 'dismissed');
  open.value = false;
}

// Tocar fora da folha conta como "Agora não": a folha nunca fica a tapar a conta ou o carrinho.
const sheet = ref<HTMLElement | null>(null);
function onOutside(e: PointerEvent) {
  if (sheet.value && !sheet.value.contains(e.target as Node)) dismiss();
}
watch(open, (isOpen) => {
  if (isOpen) setTimeout(() => document.addEventListener('pointerdown', onOutside, true), 0);
  else document.removeEventListener('pointerdown', onOutside, true);
});
onBeforeUnmount(() => document.removeEventListener('pointerdown', onOutside, true));

async function send() {
  if (!canSend.value) return;
  sending.value = true;
  error.value = '';
  try {
    const res = await fetch('/api/whatsapp', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ table: props.table, country: country.value, number: number.value, consent: consent.value, locale: props.locale }),
    });
    if (res.status === 201) {
      done.value = true;
      remember('accepted');
      return;
    }
    const body = await res.json().catch(() => ({}));
    error.value = body?.errors ? (Object.values(body.errors)[0] as string[])[0] : body?.message || t.error;
  } catch {
    error.value = t.error;
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <section
    v-if="open"
    ref="sheet"
    data-wa-prompt
    role="dialog"
    aria-modal="false"
    aria-labelledby="wa-titulo"
    class="float-in fixed inset-x-0 bottom-0 z-[60] mx-auto grid max-w-[480px] gap-3.5 rounded-t-[20px] bg-surface px-5 pt-5 pb-[max(20px,env(safe-area-inset-bottom))] text-text shadow-[0_-10px_30px_rgba(0,0,0,0.3)] ring-1 ring-border"
  >
    <template v-if="!done">
      <div class="grid gap-1">
        <h2 id="wa-titulo" class="display text-[22px] font-semibold">{{ t.title }}</h2>
        <p class="text-muted">{{ t.text(restaurant) }}</p>
      </div>
      <form class="grid gap-3" @submit.prevent="send">
        <div class="grid gap-1.5">
          <label for="wa-numero" class="text-[14px] font-semibold">{{ t.number }}</label>
          <div class="flex gap-2">
            <input
              v-model="country"
              :aria-label="t.country"
              inputmode="tel"
              autocomplete="tel-country-code"
              maxlength="5"
              class="min-h-11 w-[72px] rounded-md bg-bg px-2 text-center ring-[1.5px] ring-border ring-inset"
            />
            <input
              id="wa-numero"
              v-model="number"
              data-wa-number
              type="tel"
              inputmode="tel"
              autocomplete="tel-national"
              placeholder="912 345 678"
              maxlength="20"
              class="min-h-11 min-w-0 flex-1 rounded-md bg-bg px-3 ring-[1.5px] ring-border ring-inset"
            />
          </div>
        </div>
        <label class="flex cursor-pointer items-start gap-3 text-[14px] leading-snug">
          <input v-model="consent" data-wa-consent type="checkbox" class="mt-0.5 size-[22px] flex-none accent-[var(--qm-primary)]" />
          <span>{{ t.consent(restaurant) }}</span>
        </label>
        <p v-if="error" role="alert" class="text-[14px] font-medium text-danger">{{ error }}</p>
        <button
          type="submit"
          data-wa-send
          :disabled="!canSend"
          class="min-h-12 rounded-md bg-accent px-5 font-semibold text-on-accent disabled:cursor-not-allowed disabled:opacity-45"
        >
          {{ t.send }}
        </button>
        <button type="button" data-wa-dismiss class="min-h-11 font-semibold text-muted underline-offset-4 hover:underline" @click="dismiss">{{ t.dismiss }}</button>
      </form>
    </template>
    <div v-else role="status" class="grid gap-3">
      <h2 id="wa-titulo" class="display text-[22px] font-semibold">{{ t.thanksTitle }}</h2>
      <p class="text-muted">{{ t.thanksText(restaurant) }}</p>
      <button type="button" class="min-h-12 rounded-md bg-primary px-5 font-semibold text-on-primary" @click="dismiss">{{ t.backToMenu }}</button>
    </div>
  </section>
</template>
