<script setup lang="ts">
// Cartões de mesa para imprimir: A4, 6 por folha (2 × 3), para cortar e pôr num suporte.
import { ensureContrast } from '@qmenu/ui/contrast';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ venue: { name: string; primary: string; accent: string }; cards: { id: number; label: string; qr: string }[] }>();
// Cores da marca ajustadas para se lerem impressas em papel branco (ex.: lima fica num verde legível).
const ink = computed(() => ({ primary: ensureContrast(props.venue.primary, '#FFFFFF', 4.5), accent: ensureContrast(props.venue.accent, '#FFFFFF', 4.5) }));
const print = () => window.print();
</script>

<template>
    <Head :title="`Cartões de mesa · ${venue.name}`" />
    <div class="print-page min-h-screen bg-[#EADBC6] p-6 text-[#24231F]">
        <div class="no-print mx-auto mb-6 flex max-w-[210mm] flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="font-display text-2xl font-bold">Cartões de mesa</h1>
                <p class="text-sm">{{ cards.length }} cartões · A4, 6 por folha. Imprima em tamanho real (100%) e corte pelas linhas.</p>
            </div>
            <button type="button" class="rounded-md bg-[#0F3340] px-4 py-2.5 font-semibold text-white" @click="print">Imprimir</button>
        </div>
        <p v-if="!cards.length" class="no-print mx-auto max-w-[210mm] rounded-md bg-[#FBF6EF] p-6">Não há mesas ativas para imprimir.</p>

        <div class="sheet mx-auto grid max-w-[210mm] grid-cols-2 bg-white">
            <article v-for="c in cards" :key="c.id" class="card grid content-between justify-items-center gap-3 border border-dashed border-[#C9D6D9] bg-white p-[8mm] text-center">
                <span class="font-mono text-xs font-medium uppercase tracking-[0.12em]" :style="{ color: ink.accent }">Mesa {{ c.label }}</span>
                <h2 class="font-display text-[22px] font-bold leading-tight" :style="{ color: ink.primary }">Aponte a câmara.<br />O menu abre aqui.</h2>
                <img :src="c.qr" :alt="`QR da mesa ${c.label}`" class="size-[46mm]" />
                <p class="text-xs leading-snug">Sem app para instalar. Peça e pague pelo telemóvel.<br /><span lang="en">Scan to see the menu, order and pay.</span></p>
                <p class="font-display text-sm font-bold">{{ venue.name }}</p>
            </article>
        </div>
    </div>
</template>

<style scoped>
.card {
    height: 99mm;
}
@media print {
    @page {
        size: A4;
        margin: 0;
    }
    .print-page {
        background: white;
        padding: 0;
    }
    .no-print {
        display: none;
    }
    .card {
        break-inside: avoid;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
</style>
