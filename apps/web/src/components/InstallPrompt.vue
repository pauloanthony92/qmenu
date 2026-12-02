<script setup lang="ts">
// Convite para instalar o menu no ecrã principal. Só aparece depois da primeira experiência
// (pedido servido, conta paga, encomenda feita ou reserva pedida), uma vez, e "Agora não" cala-o 30 dias.
// Android/Chrome: usa o pedido nativo do browser. iPhone (Safari): explica os dois toques.
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { ui, type Locale } from '../lib/i18n';
import { isExperienced } from '../lib/experience';

const props = defineProps<{ restaurant: string; locale: Locale }>();
const t = ui(props.locale).install;

type InstallEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: string }> };
const KEY = 'qmenu:install-dismissed';
const show = ref(false);
const ios = ref(false);
let deferred: InstallEvent | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;

const standalone = () => window.matchMedia('(display-mode: standalone)').matches || (navigator as unknown as { standalone?: boolean }).standalone === true;
const isIosSafari = () => /iphone|ipad|ipod/i.test(navigator.userAgent) && /safari/i.test(navigator.userAgent) && !/crios|fxios|edgios/i.test(navigator.userAgent);
function dismissedRecently(): boolean {
  try {
    const at = Number(localStorage.getItem(KEY) || 0);
    return Date.now() - at < 30 * 86_400_000;
  } catch {
    return true;
  }
}

function maybeShow() {
  if (show.value || standalone() || dismissedRecently() || !isExperienced()) return;
  deferred ??= (window as unknown as { __qmInstall?: InstallEvent }).__qmInstall ?? null;
  ios.value = !deferred && isIosSafari();
  if (!deferred && !ios.value) return; // browser sem instalação (ex.: Firefox no computador)
  clearTimeout(timer);
  timer = setTimeout(() => (show.value = true), 2500); // deixa ler a confirmação primeiro
}

function onPrompt(e: Event) {
  e.preventDefault();
  deferred = e as InstallEvent;
  maybeShow();
}
async function install() {
  if (!deferred) return;
  show.value = false;
  await deferred.prompt();
  await deferred.userChoice.catch(() => null);
  deferred = null;
  remember();
}
function remember() {
  try {
    localStorage.setItem(KEY, String(Date.now()));
  } catch {
    /* sem armazenamento */
  }
}
function later() {
  show.value = false;
  remember();
}

onMounted(() => {
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
  window.addEventListener('beforeinstallprompt', onPrompt);
  window.addEventListener('qmenu:experienced', maybeShow);
  window.addEventListener('appinstalled', later);
  maybeShow();
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  window.removeEventListener('beforeinstallprompt', onPrompt);
  window.removeEventListener('qmenu:experienced', maybeShow);
  window.removeEventListener('appinstalled', later);
});
</script>

<template>
  <section
    v-if="show"
    data-install
    role="dialog"
    aria-labelledby="instalar-titulo"
    class="float-in fixed inset-x-4 bottom-[calc(76px+env(safe-area-inset-bottom))] z-[45] mx-auto grid max-w-[528px] gap-3 rounded-lg bg-surface p-4 shadow-lg ring-1 ring-border"
  >
    <div class="grid grid-cols-[40px_1fr] items-start gap-3">
      <img src="/icon-192.png" alt="" width="40" height="40" class="size-10 rounded-[10px]" />
      <div class="grid gap-1">
        <h2 id="instalar-titulo" class="display text-[18px] leading-tight font-semibold">{{ ios ? t.iosTitle : t.title(restaurant) }}</h2>
        <p v-if="!ios" class="text-[13px] text-muted">{{ t.text }}</p>
        <ol v-else class="grid list-decimal gap-1 pl-4 text-[13px] text-muted">
          <li v-for="s in t.iosSteps" :key="s">{{ s }}</li>
        </ol>
      </div>
    </div>
    <div class="flex justify-end gap-2">
      <button type="button" class="min-h-11 rounded-md px-4 font-semibold text-muted" @click="later">{{ ios ? t.ok : t.later }}</button>
      <button v-if="!ios" type="button" class="min-h-11 rounded-md bg-primary px-4 font-semibold text-on-primary" @click="install">{{ t.button }}</button>
    </div>
  </section>
</template>
