<script setup lang="ts">
// Registo, passos 2 e 3: o restaurante e o horário. Envia tudo no fim.
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import HoursEditor, { type Period } from '@/components/HoursEditor.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ root_domain: string; first: boolean }>();

const step = ref<2 | 3>(2);
const form = useForm({
    name: '',
    service_mode: 'mesa' as 'mesa' | 'balcao',
    slug: '',
    address: '',
    phone: '',
    nif: '',
    locales: ['pt', 'en'] as string[],
    hours: [] as Period[],
});

// Endereço: sugerido a partir do nome até o dono o mexer; verificado ao vivo.
const slugTouched = ref(false);
const address = ref<{ ok: boolean; message: string | null } | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
async function check(params: Record<string, string>) {
    const res = await fetch(`/registo/endereco?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json' } });
    return res.ok ? res.json() : null;
}
watch(
    () => form.name,
    (name) => {
        if (slugTouched.value || !name.trim()) return;
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const data = await check({ name });
            if (data?.suggestion && !slugTouched.value) form.slug = data.suggestion;
        }, 400);
    },
);
let slugTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => form.slug,
    (slug) => {
        address.value = null;
        clearTimeout(slugTimer);
        if (!slug) return;
        slugTimer = setTimeout(async () => (address.value = await check({ slug })), 400);
    },
);

const nifOk = computed(() => /^\d{9}$/.test(form.nif));
const canContinue = computed(() => form.name.trim() && form.slug && address.value?.ok !== false && nifOk.value);

const step2Fields = ['name', 'service_mode', 'slug', 'address', 'phone', 'nif', 'locales'];
function submit() {
    form.post('/registo/restaurante', {
        onError: (errors) => {
            if (Object.keys(errors).some((k) => step2Fields.includes(k))) step.value = 2;
        },
    });
}
const toggleLocale = (l: string) => (form.locales = form.locales.includes(l) ? form.locales.filter((x) => x !== l) : [...form.locales, l]);
</script>

<template>
    <Head title="O seu restaurante" />
    <div class="min-h-dvh bg-background px-4 py-8 text-foreground">
        <div class="mx-auto grid max-w-xl gap-6">
            <header class="flex items-center justify-between">
                <span class="flex items-center gap-2 font-display text-xl font-bold"><AppLogoIcon class="size-7" />QMenu</span>
                <span class="font-mono text-xs uppercase tracking-wider text-muted-foreground">Passo {{ step }} de 3</span>
            </header>
            <div class="h-1.5 overflow-hidden rounded-full bg-secondary" aria-hidden="true">
                <div class="h-full bg-primary transition-all" :style="{ width: `${(step / 3) * 100}%` }" />
            </div>

            <form class="grid gap-6 rounded-xl bg-card p-6 ring-1 ring-inset ring-border" @submit.prevent="step === 2 ? (step = 3) : submit()">
                <template v-if="step === 2">
                    <div>
                        <h1 class="font-display text-2xl font-bold">O seu restaurante</h1>
                        <p class="text-sm text-muted-foreground">Pode mudar tudo isto mais tarde.</p>
                    </div>

                    <div class="grid gap-1.5">
                        <label for="r-nome" class="font-semibold">Nome do restaurante</label>
                        <input id="r-nome" v-model="form.name" required maxlength="80" autofocus class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        <p v-if="form.errors.name" class="text-sm font-medium text-qm-danger">{{ form.errors.name }}</p>
                    </div>

                    <fieldset class="grid gap-2">
                        <legend class="mb-1.5 font-semibold">Como serve os clientes?</legend>
                        <label class="flex items-start gap-3 rounded-md p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary">
                            <input v-model="form.service_mode" type="radio" value="mesa" class="mt-1 size-4" />
                            <span><b>À mesa</b><br /><small class="text-muted-foreground">Cada mesa tem um QR. Pedem e pagam pelo telemóvel.</small></span>
                        </label>
                        <label class="flex items-start gap-3 rounded-md p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary">
                            <input v-model="form.service_mode" type="radio" value="balcao" class="mt-1 size-4" />
                            <span><b>Ao balcão</b><br /><small class="text-muted-foreground">Pedem pelo telemóvel e levantam com o número do pedido.</small></span>
                        </label>
                    </fieldset>

                    <div class="grid gap-1.5">
                        <label for="r-endereco" class="font-semibold">Endereço do seu menu</label>
                        <div class="flex min-h-11 items-center rounded-md border-[1.5px] border-input bg-background focus-within:ring-2 focus-within:ring-ring">
                            <input
                                id="r-endereco"
                                v-model="form.slug"
                                required
                                maxlength="30"
                                class="min-w-0 flex-1 bg-transparent px-3 text-right"
                                aria-describedby="r-endereco-estado"
                                @input="slugTouched = true; form.slug = form.slug.toLowerCase().replace(/[^a-z0-9-]/g, '')"
                            />
                            <span class="pr-3 text-muted-foreground">.{{ props.root_domain }}</span>
                        </div>
                        <p id="r-endereco-estado" class="text-sm" :class="form.errors.slug || address?.ok === false ? 'font-medium text-qm-danger' : 'text-muted-foreground'">
                            {{ form.errors.slug ?? (address === null ? 'É o endereço que vai no QR.' : address.ok ? 'Disponível.' : address.message) }}
                        </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <label for="r-nif" class="font-semibold">NIF</label>
                            <input id="r-nif" v-model="form.nif" required inputmode="numeric" maxlength="9" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 tabular-nums" @input="form.nif = form.nif.replace(/\D/g, '')" />
                            <p v-if="form.errors.nif" class="text-sm font-medium text-qm-danger">{{ form.errors.nif }}</p>
                            <p v-else class="text-xs text-muted-foreground">Vai nas faturas da mensalidade.</p>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="r-telefone" class="font-semibold">Telefone <small class="font-normal text-muted-foreground">opcional</small></label>
                            <input id="r-telefone" v-model="form.phone" inputmode="tel" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <label for="r-morada" class="font-semibold">Morada <small class="font-normal text-muted-foreground">aparece no menu</small></label>
                        <input id="r-morada" v-model="form.address" maxlength="160" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                    </div>
                    <fieldset class="flex flex-wrap items-center gap-4">
                        <legend class="mb-1.5 font-semibold">Idiomas do menu</legend>
                        <label class="flex items-center gap-2"><input type="checkbox" checked disabled class="size-4" />Português</label>
                        <label class="flex items-center gap-2"><input type="checkbox" :checked="form.locales.includes('en')" class="size-4" @change="toggleLocale('en')" />Inglês</label>
                    </fieldset>

                    <div class="flex items-center justify-between gap-3">
                        <Link v-if="!first" href="/pedidos/sala" class="text-sm font-semibold text-muted-foreground">Cancelar</Link>
                        <span v-else />
                        <button type="submit" class="min-h-11 rounded-md bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-50" :disabled="!canContinue">Seguinte</button>
                    </div>
                </template>

                <template v-else>
                    <div>
                        <h1 class="font-display text-2xl font-bold">Quando está aberto?</h1>
                        <p class="text-sm text-muted-foreground">Fora destas horas, o menu mostra-se mas não aceita pedidos.</p>
                    </div>
                    <HoursEditor v-model="form.hours" :errors="form.errors" />
                    <div class="flex items-center justify-between gap-3">
                        <button type="button" class="text-sm font-semibold text-muted-foreground" @click="step = 2">Voltar</button>
                        <button type="submit" class="min-h-11 rounded-md bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-50" :disabled="form.processing || !form.hours.length">
                            {{ form.processing ? 'A criar…' : 'Criar o meu restaurante' }}
                        </button>
                    </div>
                </template>
            </form>
        </div>
    </div>
</template>
