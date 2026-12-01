<script setup lang="ts">
// Horário: até 2 períodos por dia (almoço e jantar). Usado no registo e na página Horário.
import { computed } from 'vue';

export type Period = { weekday: number; opens: string; closes: string };

const model = defineModel<Period[]>({ required: true });
defineProps<{ errors?: Record<string, string> }>();

// Segunda primeiro, como se lê em Portugal (0 = domingo, como no servidor).
const DAYS = [
    [1, 'Segunda'],
    [2, 'Terça'],
    [3, 'Quarta'],
    [4, 'Quinta'],
    [5, 'Sexta'],
    [6, 'Sábado'],
    [0, 'Domingo'],
] as const;

const byDay = computed(() => DAYS.map(([d, label]) => ({ day: d, label, periods: model.value.filter((p) => p.weekday === d) })));

function setAll(periods: [string, string][]) {
    model.value = DAYS.flatMap(([d]) => periods.map(([opens, closes]) => ({ weekday: d, opens, closes })));
}
function add(day: number) {
    const has = model.value.filter((p) => p.weekday === day);
    model.value = [...model.value, has.length ? { weekday: day, opens: '19:00', closes: '23:00' } : { weekday: day, opens: '12:00', closes: '15:00' }];
}
function remove(p: Period) {
    model.value = model.value.filter((x) => x !== p);
}
</script>

<template>
    <div class="grid gap-4">
        <div class="flex flex-wrap gap-2">
            <button type="button" class="rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-secondary" @click="setAll([['12:00', '15:00'], ['19:00', '23:00']])">
                Todos os dias 12–15 e 19–23
            </button>
            <button type="button" class="rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-secondary" @click="setAll([['08:00', '20:00']])">Todos os dias 8–20</button>
            <button type="button" class="rounded-md px-3 py-2 text-sm text-muted-foreground hover:text-foreground" @click="model = []">Limpar</button>
        </div>

        <div class="grid gap-1">
            <div v-for="d in byDay" :key="d.day" class="grid grid-cols-[88px_1fr] items-start gap-3 border-t border-border py-2 first:border-t-0">
                <span class="pt-2 font-semibold">{{ d.label }}</span>
                <div class="flex flex-wrap items-center gap-2">
                    <span v-if="!d.periods.length" class="py-2 text-sm text-muted-foreground">Fechado</span>
                    <div v-for="(p, i) in d.periods" :key="i" class="flex items-center gap-1.5 rounded-md bg-card px-2 py-1 ring-1 ring-inset ring-border">
                        <input v-model="p.opens" type="time" class="rounded bg-transparent px-1 tabular-nums" :aria-label="`${d.label}, abre`" />
                        <span aria-hidden="true">–</span>
                        <input v-model="p.closes" type="time" class="rounded bg-transparent px-1 tabular-nums" :aria-label="`${d.label}, fecha`" />
                        <button type="button" class="px-1 text-muted-foreground hover:text-qm-danger" :aria-label="`Tirar período de ${d.label}`" @click="remove(p)">×</button>
                    </div>
                    <button v-if="d.periods.length < 2" type="button" class="py-2 text-sm font-semibold text-muted-foreground hover:text-foreground" @click="add(d.day)">
                        + {{ d.periods.length ? 'Jantar' : 'Abrir' }}
                    </button>
                </div>
            </div>
        </div>
        <p class="text-xs text-muted-foreground">Se fecha depois da meia-noite, indique a hora de fecho (por exemplo 19:00–01:00).</p>
        <p v-for="(msg, key) in errors" v-show="String(key).startsWith('hours')" :key="key" class="text-sm font-medium text-qm-danger">{{ msg }}</p>
    </div>
</template>
