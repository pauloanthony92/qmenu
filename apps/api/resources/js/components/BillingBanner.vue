<script setup lang="ts">
// Aviso da mensalidade no topo do painel (só para o dono).
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<SharedData>();
const billing = computed(() => page.props.billing);
const text = computed(() => {
    const b = billing.value;
    if (!b) return null;
    if (b.state === 'trial') return b.trial_days_left === 0 ? 'O período grátis termina hoje.' : `Faltam ${b.trial_days_left} dias do período grátis.`;
    if (b.state === 'past_due') return 'O pagamento da mensalidade falhou.';
    if (b.state === 'suspended') return 'Mensalidade suspensa: os pedidos estão desligados.';
    if (b.state === 'offline') return 'O seu site saiu do ar por falta de pagamento.';
    return null;
});
</script>

<template>
    <div v-if="billing && text" role="status" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-border px-4 py-2.5 text-sm md:px-6" :class="billing.state === 'trial' ? 'bg-qm-accent-soft' : 'bg-qm-danger-soft text-qm-danger'">
        <span class="flex-1"><b>{{ text }}</b> Adicione um cartão para continuar a receber pedidos.</span>
        <Link href="/mensalidade" class="font-semibold underline">Mensalidade</Link>
    </div>
</template>
