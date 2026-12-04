<script setup lang="ts">
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { bellOn, setBell } from '@/composables/useBell';
import { setVoice, voiceOn, voiceSupported } from '@/composables/useVoice';
import { Bell, BellOff, Megaphone, MegaphoneOff } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

defineProps<{ current: 'sala' | 'balcao' | 'cozinha' }>();

const page = usePage<SharedData>();
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

// Mensagens do servidor (conta fechada, pedido que já mudou de estado).
watch(
    () => page.props.flash,
    (f) => {
        const text = f?.error ?? f?.success;
        if (!text) return;
        message.value = { type: f?.error ? 'error' : 'success', text };
        clearTimeout(timer);
        timer = setTimeout(() => (message.value = null), 3500);
    },
    { immediate: true, deep: true },
);
const restaurant = computed(() => page.props.restaurant);
const pending = computed(() => Number(page.props.pending_orders ?? 0));
</script>

<template>
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
        <div class="flex flex-wrap items-center gap-4">
            <h1 class="font-display text-[26px] font-bold leading-tight tracking-tight">Pedidos ao vivo</h1>
            <nav class="inline-flex rounded-full bg-secondary p-[3px]" aria-label="Vista">
                <Link
                    href="/pedidos/sala"
                    :aria-current="current === 'sala' ? 'page' : undefined"
                    class="rounded-full px-4 py-2 font-semibold aria-[current=page]:bg-card aria-[current=page]:shadow-sm"
                    >Sala</Link
                >
                <Link
                    v-if="restaurant?.confirm_orders || current === 'balcao'"
                    href="/pedidos/balcao"
                    :aria-current="current === 'balcao' ? 'page' : undefined"
                    class="relative rounded-full px-4 py-2 font-semibold aria-[current=page]:bg-card aria-[current=page]:shadow-sm"
                    >Balcão<span
                        v-if="pending"
                        class="ml-1.5 inline-grid min-w-5 place-items-center rounded-full bg-qm-accent px-1 text-[11px] leading-5 text-qm-on-accent"
                        :aria-label="`${pending} por confirmar`"
                        >{{ pending }}</span
                    ></Link
                >
                <Link
                    href="/pedidos/cozinha"
                    :aria-current="current === 'cozinha' ? 'page' : undefined"
                    class="rounded-full px-4 py-2 font-semibold aria-[current=page]:bg-card aria-[current=page]:shadow-sm"
                    >Cozinha</Link
                >
            </nav>
            <button
                type="button"
                class="inline-flex min-h-11 items-center gap-2 rounded-full px-4 font-semibold ring-[1.5px] ring-inset ring-border"
                :aria-pressed="bellOn"
                :title="bellOn ? 'Desligar o som dos avisos' : 'Ligar o som dos avisos'"
                @click="setBell(!bellOn)"
            >
                <component :is="bellOn ? Bell : BellOff" class="size-4" aria-hidden="true" />
                {{ bellOn ? 'Som ligado' : 'Som desligado' }}
            </button>
            <button
                v-if="voiceSupported"
                type="button"
                class="inline-flex min-h-11 items-center gap-2 rounded-full px-4 font-semibold ring-[1.5px] ring-inset ring-border aria-pressed:bg-primary aria-pressed:text-primary-foreground aria-pressed:ring-primary"
                :aria-pressed="voiceOn"
                :title="voiceOn ? 'Desligar os avisos por voz neste ecrã' : 'Ligar os avisos por voz neste ecrã (ex.: «Mesa 7 está a chamar»)'"
                @click="setVoice(!voiceOn)"
            >
                <component :is="voiceOn ? Megaphone : MegaphoneOff" class="size-4" aria-hidden="true" />
                {{ voiceOn ? 'Voz ligada' : 'Voz desligada' }}
            </button>
            <span class="inline-flex items-center gap-1.5 text-sm font-medium text-qm-success"><span class="size-2 rounded-full bg-current"></span>Ao vivo</span>
        </div>
        <slot />
    </header>
    <p v-if="restaurant?.service === 'balcao' && current === 'sala'" class="mt-3 text-sm text-muted-foreground">
        Este restaurante serve ao balcão: os pedidos aparecem na Cozinha com o número do dia.
    </p>
    <div
        v-if="message"
        role="status"
        class="fixed bottom-6 left-1/2 z-50 max-w-[min(480px,calc(100%-32px))] -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg"
        :class="message.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'"
    >
        {{ message.text }}
    </div>
</template>
