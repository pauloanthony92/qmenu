<script setup lang="ts">
import { money } from '@/composables/useLiveOrders';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Text = Record<string, string>;
type Option = { id: number | null; name: Text; extra_cents: number };
type Group = { id: number | null; name: Text; required: boolean; options: Option[] };
type Dish = {
    id: number; category_id: number; is_sample: boolean; name: Text; description: Text; price_cents: number; photo_url: string | null;
    tag: string | null; allergens: string[]; sold_out: boolean; is_visible: boolean; option_groups: Group[];
};
type Category = { id: number; name: Text; dishes: Dish[] };

const props = defineProps<{ canEdit: boolean; locales: string[]; allergens: string[]; tags: string[]; categories: Category[] }>();
const page = usePage<SharedData>();

const ALLERGEN_PT: Record<string, string> = {
    gluten: 'Glúten', crustaceans: 'Crustáceos', eggs: 'Ovos', fish: 'Peixes', peanuts: 'Amendoins', soy: 'Soja', milk: 'Leite',
    nuts: 'Frutos de casca rija', celery: 'Aipo', mustard: 'Mostarda', sesame: 'Sésamo', sulphites: 'Sulfitos', lupin: 'Tremoço', molluscs: 'Moluscos',
};
const TAG_PT: Record<string, string> = { chef: 'Sugestão do chef', house: 'Da casa', vegetarian: 'Vegetariano', spicy: 'Picante', new: 'Novo' };
const LANG: Record<string, string> = { pt: 'português', en: 'inglês' };

const dishes = computed(() => props.categories.flatMap((c) => c.dishes));
const selectedId = ref<number | null>(page.props.flash?.selected ?? dishes.value[0]?.id ?? null);
const selected = computed(() => dishes.value.find((d) => d.id === selectedId.value) ?? null);
const lang = ref('pt');

const cents = (c: number) => (c / 100).toFixed(2).replace('.', ',');
const blankText = () => Object.fromEntries(props.locales.map((l) => [l, ''])) as Text;
const fill = (t: Text | null | undefined) => ({ ...blankText(), ...(t ?? {}) });
const toForm = (d: Dish) => ({
    category_id: d.category_id,
    name: fill(d.name),
    description: fill(d.description),
    price: d.price_cents ? cents(d.price_cents) : '',
    tag: d.tag,
    allergens: [...d.allergens],
    sold_out: d.sold_out,
    is_visible: d.is_visible,
    option_groups: d.option_groups.map((g) => ({
        id: g.id, name: fill(g.name), required: g.required,
        options: g.options.map((o) => ({ id: o.id, name: fill(o.name), extra: o.extra_cents ? cents(o.extra_cents) : '' })),
    })),
});
const form = useForm(selected.value ? toForm(selected.value) : toForm({ id: 0, category_id: 0, is_sample: false, name: { pt: '' }, description: {}, price_cents: 0, photo_url: null, tag: null, allergens: [], sold_out: false, is_visible: true, option_groups: [] }));

function load(d: Dish) {
    form.defaults(toForm(d));
    form.reset();
    form.clearErrors();
}
watch(selected, (d) => d && load(d));

const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const say = (type: 'success' | 'error', text: string) => {
    notice.value = { type, text };
    setTimeout(() => (notice.value = null), 4000);
};
watch(
    () => page.props.flash,
    (f) => {
        if (f?.selected) selectedId.value = f.selected;
        if (f?.error || f?.success) say(f.error ? 'error' : 'success', (f.error ?? f.success)!);
    },
    { deep: true },
);

function select(id: number) {
    if (id === selectedId.value) return;
    if (form.isDirty) return say('error', 'Guarde ou descarte as alterações antes de mudar de prato.');
    selectedId.value = id;
    lang.value = 'pt';
}
function save() {
    if (!selected.value) return;
    form.put(`/menu/pratos/${selected.value.id}`, {
        preserveScroll: true,
        onSuccess: () => selected.value && load(selected.value),
        onError: (e) => {
            if (Object.keys(e).some((k) => k.startsWith('name.pt'))) lang.value = 'pt';
        },
    });
}
// Apagar um prato: confirma no próprio botão (os pedidos antigos guardam o nome e o preço).
const confirmingDelete = ref(false);
function destroy() {
    if (!selected.value) return;
    if (!confirmingDelete.value) {
        confirmingDelete.value = true;
        setTimeout(() => (confirmingDelete.value = false), 4000);
        return;
    }
    confirmingDelete.value = false;
    const id = selected.value.id;
    router.delete(`/menu/pratos/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedId.value = dishes.value.find((d) => d.id !== id)?.id ?? null;
        },
    });
}
function discard() {
    form.reset();
    form.clearErrors();
}
function toggleSoldOut(d: Dish) {
    router.post(`/menu/pratos/${d.id}/esgotado`, { sold_out: !d.sold_out }, {
        preserveScroll: true,
        onSuccess: () => {
            // Mantém o formulário em linha com o interruptor, sem marcar alterações por guardar.
            if (selected.value && selected.value.id === d.id) {
                form.sold_out = selected.value.sold_out;
                form.defaults('sold_out', selected.value.sold_out);
            }
        },
    });
}

// Novo prato
// ---------- Categorias
const editingCat = ref<number | null>(null);
const catName = ref({ pt: '', en: '' });
const newCat = ref<{ pt: string; en: string } | null>(null);
const catError = ref<string | null>(null);
const opts = { preserveScroll: true, onError: (e: Record<string, string>) => (catError.value = Object.values(e)[0] ?? null), onSuccess: () => (catError.value = null) };
function renameCat(c: Category) {
    editingCat.value = c.id;
    catName.value = { pt: c.name.pt ?? '', en: c.name.en ?? '' };
}
const saveCat = (c: Category) => router.put(`/menu/categorias/${c.id}`, { name: catName.value }, { ...opts, onSuccess: () => ((editingCat.value = null), (catError.value = null)) });
const createCat = () => newCat.value && router.post('/menu/categorias', { name: newCat.value }, { ...opts, onSuccess: () => ((newCat.value = null), (catError.value = null)) });
function moveCat(i: number, delta: -1 | 1) {
    const ids = props.categories.map((c) => c.id);
    [ids[i], ids[i + delta]] = [ids[i + delta], ids[i]];
    router.post('/menu/categorias/ordem', { ordem: ids }, opts);
}
const deleteCat = (c: Category) => router.delete(`/menu/categorias/${c.id}`, opts);

const adding = ref<number | null>(null);
const newName = ref('');
function addDish(categoryId: number) {
    router.post('/menu/pratos', { category_id: categoryId, name: newName.value }, {
        preserveScroll: true,
        onSuccess: () => {
            adding.value = null;
            newName.value = '';
        },
    });
}

// Opções
const addGroup = () => form.option_groups.push({ id: null, name: { ...blankText(), pt: 'Acompanhamento' }, required: true, options: [{ id: null, name: blankText(), extra: '' }] });
const addOption = (g: (typeof form.option_groups)[number]) => g.options.push({ id: null, name: blankText(), extra: '' });

// Foto
const uploading = ref(false);
function uploadPhoto(e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file || !selected.value) return;
    uploading.value = true;
    router.post(`/menu/pratos/${selected.value.id}/foto`, { photo: file }, {
        forceFormData: true,
        preserveScroll: true,
        onError: (errs) => say('error', errs.photo ?? 'Não foi possível carregar a foto.'),
        onFinish: () => {
            uploading.value = false;
            (e.target as HTMLInputElement).value = '';
        },
    });
}
const removePhoto = () => selected.value && router.delete(`/menu/pratos/${selected.value.id}/foto`, { preserveScroll: true });

// Pré-visualização com os dados do formulário
const pv = computed(() => {
    const name = form.name[lang.value] || form.name.pt || 'Sem nome';
    const desc = form.description[lang.value] || form.description.pt;
    const n = parseFloat(String(form.price).replace(',', '.'));
    return { name, desc, price: Number.isFinite(n) && n > 0 ? money(Math.round(n * 100)) : '—', missing: lang.value !== 'pt' && !form.name[lang.value] };
});
const err = (k: string) => (form.errors as Record<string, string>)[k];
</script>

<template>
    <Head title="Menu" />
    <AppLayout :breadcrumbs="[{ title: 'Menu', href: '/menu' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                <div class="flex flex-wrap items-baseline gap-4">
                    <h1 class="font-display text-[26px] font-bold tracking-tight">Menu</h1>
                    <span class="text-muted-foreground">{{ dishes.length }} pratos · {{ categories.length }} categorias · {{ locales.join(', ').toUpperCase() }}</span>
                </div>
                <a v-if="page.props.restaurant" :href="page.props.restaurant.site_url" target="_blank" rel="noopener" class="rounded-md px-3 py-2 text-sm font-semibold ring-[1.5px] ring-inset ring-border">Ver menu público</a>
            </header>

            <div class="grid items-start gap-6 lg:grid-cols-[260px_minmax(0,1fr)] 2xl:grid-cols-[260px_minmax(0,1fr)_320px]">
                <!-- Lista de pratos com esgotados -->
                <nav class="grid gap-4 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:overflow-auto" aria-label="Pratos">
                    <p v-if="catError" role="alert" class="rounded-md bg-qm-danger-soft px-3 py-2 text-sm font-medium text-qm-danger">{{ catError }}</p>
                    <div v-for="(c, ci) in categories" :key="c.id" class="grid gap-0.5">
                        <form v-if="editingCat === c.id" class="mb-1 grid gap-1.5 rounded-md bg-card p-2 ring-1 ring-inset ring-border" @submit.prevent="saveCat(c)">
                            <input v-model="catName.pt" required maxlength="40" class="min-h-9 rounded-md border-[1.5px] border-input bg-background px-2 text-sm" aria-label="Nome da categoria em português" />
                            <input v-if="locales.includes('en')" v-model="catName.en" maxlength="40" placeholder="Em inglês" class="min-h-9 rounded-md border-[1.5px] border-input bg-background px-2 text-sm" aria-label="Nome da categoria em inglês" />
                            <div class="flex gap-2">
                                <button type="submit" class="rounded-md bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground">Guardar</button>
                                <button type="button" class="px-2 text-sm text-muted-foreground" @click="editingCat = null">Cancelar</button>
                            </div>
                        </form>
                        <div v-else class="group mb-1 flex items-center gap-1">
                            <h2 class="flex-1 font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">{{ c.name.pt }}</h2>
                            <template v-if="canEdit">
                                <button type="button" class="rounded px-1 text-xs text-muted-foreground hover:text-foreground disabled:opacity-30" :disabled="ci === 0" :aria-label="`Subir ${c.name.pt}`" @click="moveCat(ci, -1)">↑</button>
                                <button type="button" class="rounded px-1 text-xs text-muted-foreground hover:text-foreground disabled:opacity-30" :disabled="ci === categories.length - 1" :aria-label="`Descer ${c.name.pt}`" @click="moveCat(ci, 1)">↓</button>
                                <button type="button" class="rounded px-1 text-xs text-muted-foreground hover:text-foreground" :aria-label="`Mudar o nome de ${c.name.pt}`" @click="renameCat(c)">Nome</button>
                                <button v-if="!c.dishes.length" type="button" class="rounded px-1 text-xs text-muted-foreground hover:text-qm-danger" :aria-label="`Apagar ${c.name.pt}`" @click="deleteCat(c)">Apagar</button>
                            </template>
                        </div>
                        <div
                            v-for="d in c.dishes"
                            :key="d.id"
                            class="grid grid-cols-[1fr_auto] items-center gap-2 rounded-md py-2 pl-3 pr-2 hover:bg-card"
                            :class="d.id === selectedId && 'bg-card ring-2 ring-inset ring-primary'"
                        >
                            <button type="button" class="grid min-w-0 text-left" @click="select(d.id)">
                                <b class="truncate font-semibold" :class="d.sold_out && 'text-muted-foreground line-through'">{{ d.name.pt }}</b>
                                <small class="text-xs tabular-nums text-muted-foreground">
                                    <template v-if="d.is_sample"><span class="font-semibold text-qm-accent-text">exemplo</span> · </template>{{ d.price_cents ? money(d.price_cents) : 'sem preço' }}<template v-if="d.sold_out"> · esgotado</template><template v-if="!d.is_visible"> · escondido</template>
                                </small>
                            </button>
                            <label class="flex items-center gap-1.5 text-xs text-muted-foreground" :title="d.sold_out ? 'Esgotado' : 'Disponível'">
                                <span class="sr-only">{{ d.name.pt }} esgotado</span>
                                <input type="checkbox" role="switch" :checked="d.sold_out" class="size-5 accent-[var(--qm-danger)]" @change="toggleSoldOut(d)" />
                            </label>
                        </div>
                        <template v-if="canEdit">
                            <form v-if="adding === c.id" class="mt-1 flex gap-2 px-1" @submit.prevent="addDish(c.id)">
                                <input v-model="newName" required maxlength="60" placeholder="Nome do prato" class="min-h-9 min-w-0 flex-1 rounded-md border-[1.5px] border-input bg-background px-2 text-sm" :aria-label="`Novo prato em ${c.name.pt}`" />
                                <button type="submit" class="rounded-md bg-primary px-3 text-sm font-semibold text-primary-foreground">Criar</button>
                            </form>
                            <button v-else type="button" class="mt-1 justify-self-start px-3 text-sm font-semibold text-muted-foreground hover:text-foreground" @click="adding = c.id; newName = ''">+ Prato</button>
                        </template>
                    </div>
                    <template v-if="canEdit">
                        <form v-if="newCat" class="grid gap-1.5 rounded-md bg-card p-2 ring-1 ring-inset ring-border" @submit.prevent="createCat">
                            <input v-model="newCat.pt" required maxlength="40" placeholder="Nome da categoria" class="min-h-9 rounded-md border-[1.5px] border-input bg-background px-2 text-sm" aria-label="Nova categoria em português" />
                            <input v-if="locales.includes('en')" v-model="newCat.en" maxlength="40" placeholder="Em inglês" class="min-h-9 rounded-md border-[1.5px] border-input bg-background px-2 text-sm" aria-label="Nova categoria em inglês" />
                            <div class="flex gap-2">
                                <button type="submit" class="rounded-md bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground">Criar</button>
                                <button type="button" class="px-2 text-sm text-muted-foreground" @click="newCat = null">Cancelar</button>
                            </div>
                        </form>
                        <button v-else type="button" class="justify-self-start rounded-md px-3 py-1.5 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-card" @click="newCat = { pt: '', en: '' }">+ Categoria</button>
                    </template>
                    <p class="px-1 text-xs text-muted-foreground">O interruptor marca o prato como esgotado. Toda a equipa o pode usar durante o serviço.</p>
                </nav>

                <!-- Editor -->
                <form v-if="selected" class="grid gap-6 rounded-xl bg-card p-5 ring-1 ring-inset ring-border md:p-6" novalidate @submit.prevent="save">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-display text-2xl font-bold">{{ selected.name.pt }}</h2>
                        <div v-if="locales.length > 1" class="inline-flex gap-1 rounded-full bg-secondary p-[3px]" role="group" aria-label="Idioma do texto">
                            <button
                                v-for="l in locales"
                                :key="l"
                                type="button"
                                class="rounded-full px-3 py-1.5 font-mono text-xs uppercase tracking-wider aria-pressed:bg-card aria-pressed:shadow-sm"
                                :aria-pressed="lang === l"
                                @click="lang = l"
                            >
                                {{ l }}<template v-if="l !== 'pt' && !form.name[l]"> · falta</template>
                            </button>
                        </div>
                    </div>
                    <p v-if="!canEdit" class="rounded-md bg-qm-accent-soft px-4 py-3 text-sm">Só o dono ou o gerente editam o menu. Pode marcar pratos como esgotados na lista.</p>

                    <fieldset :disabled="!canEdit" class="grid gap-6">
                        <section class="grid gap-3">
                            <h3 class="font-display text-[17px] font-bold">Texto · {{ LANG[lang] ?? lang }}</h3>
                            <div class="grid gap-1.5">
                                <label for="f-nome" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">Nome <small class="font-normal text-muted-foreground">{{ lang === 'pt' ? 'Obrigatório' : 'Opcional' }}</small></label>
                                <input id="f-nome" v-model="form.name[lang]" maxlength="60" :placeholder="lang !== 'pt' ? form.name.pt : ''" :aria-invalid="!!err(`name.${lang}`)" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3 aria-[invalid=true]:border-qm-danger" />
                                <p v-if="err(`name.${lang}`)" class="text-sm font-medium text-qm-danger">{{ err(`name.${lang}`) }}</p>
                            </div>
                            <div class="grid gap-1.5">
                                <label for="f-desc" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">Descrição <small class="font-normal tabular-nums text-muted-foreground">{{ (form.description[lang] ?? '').length }}/140</small></label>
                                <textarea id="f-desc" v-model="form.description[lang]" maxlength="140" rows="2" :placeholder="lang !== 'pt' ? form.description.pt : ''" class="rounded-md border-[1.5px] border-input bg-background p-3"></textarea>
                            </div>
                        </section>

                        <section class="grid gap-3">
                            <h3 class="font-display text-[17px] font-bold">Preço e categoria</h3>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <div class="grid gap-1.5">
                                    <label for="f-preco" class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">Preço <small class="font-normal text-muted-foreground">IVA incluído</small></label>
                                    <div class="relative">
                                        <input id="f-preco" v-model="form.price" inputmode="decimal" :aria-invalid="!!err('price')" class="min-h-11 w-full rounded-md border-[1.5px] border-input bg-background pl-3 pr-8 text-right tabular-nums aria-[invalid=true]:border-qm-danger" />
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground">€</span>
                                    </div>
                                    <p v-if="err('price')" class="text-sm font-medium text-qm-danger">{{ err('price') }}</p>
                                </div>
                                <div class="grid gap-1.5">
                                    <label for="f-cat" class="font-semibold">Categoria</label>
                                    <select id="f-cat" v-model.number="form.category_id" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3">
                                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name.pt }}</option>
                                    </select>
                                </div>
                                <div class="grid gap-1.5">
                                    <label for="f-et" class="font-semibold">Etiqueta</label>
                                    <select id="f-et" v-model="form.tag" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3">
                                        <option :value="null">Nenhuma</option>
                                        <option v-for="t in tags" :key="t" :value="t">{{ TAG_PT[t] ?? t }}</option>
                                    </select>
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm"><input v-model="form.sold_out" type="checkbox" class="size-4 accent-[hsl(var(--primary))]" />Esgotado hoje: fica visível no menu mas não se pode pedir</label>
                            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_visible" type="checkbox" class="size-4 accent-[hsl(var(--primary))]" />Mostrar no menu público</label>
                        </section>

                        <section class="grid gap-3">
                            <h3 class="font-display text-[17px] font-bold">Foto</h3>
                            <div class="grid grid-cols-[96px_1fr] items-center gap-4 sm:grid-cols-[120px_1fr]">
                                <div class="grid aspect-square place-items-center rounded-md bg-qm-accent-soft bg-cover bg-center text-xs text-muted-foreground" :style="selected.photo_url ? `background-image:url(${selected.photo_url})` : ''">
                                    <span v-if="!selected.photo_url">Sem foto</span>
                                </div>
                                <div class="grid justify-items-start gap-2">
                                    <label class="relative cursor-pointer rounded-md px-3 py-2 text-sm font-semibold ring-[1.5px] ring-inset ring-border hover:bg-secondary">
                                        {{ uploading ? 'A carregar…' : selected.photo_url ? 'Trocar foto' : 'Carregar foto' }}
                                        <input type="file" accept="image/jpeg,image/png,image/webp" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Escolher foto do prato" :disabled="uploading || !canEdit" @change="uploadPhoto" />
                                    </label>
                                    <button v-if="selected.photo_url" type="button" class="px-1 text-sm font-semibold text-muted-foreground hover:text-foreground" @click="removePhoto">Remover foto</button>
                                    <span class="text-xs text-muted-foreground">JPG, PNG ou WebP, pelo menos 400 × 400 px. Cortamos ao centro em quadrado e comprimimos.</span>
                                </div>
                            </div>
                        </section>

                        <section class="grid gap-3">
                            <h3 class="font-display text-[17px] font-bold">Alergénios <span class="ml-1 font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Reg. UE 1169/2011</span></h3>
                            <div class="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] gap-2">
                                <label v-for="a in allergens" :key="a" class="flex min-h-10 cursor-pointer items-center gap-2 rounded-md px-2.5 py-2 text-sm ring-1 ring-inset ring-border has-[:checked]:bg-qm-accent-soft has-[:checked]:font-semibold has-[:checked]:ring-qm-accent">
                                    <input v-model="form.allergens" type="checkbox" :value="a" class="size-4 accent-[var(--qm-accent)]" />{{ ALLERGEN_PT[a] ?? a }}
                                </label>
                            </div>
                            <p class="text-xs text-muted-foreground">Marque todos os que o prato contém. Sem nenhum marcado, o menu indica que não contém nenhum dos 14.</p>
                        </section>

                        <section class="grid gap-3">
                            <h3 class="font-display text-[17px] font-bold">Opções</h3>
                            <p v-if="!form.option_groups.length" class="text-sm text-muted-foreground">Sem opções. Use para acompanhamentos, ponto da carne ou tamanhos.</p>
                            <div v-for="(g, gi) in form.option_groups" :key="gi" class="grid gap-2 rounded-md bg-background p-3 ring-1 ring-inset ring-border">
                                <div class="flex flex-wrap items-center gap-2">
                                    <input v-model="g.name[lang]" maxlength="40" :placeholder="lang !== 'pt' ? g.name.pt : 'Nome do grupo'" :aria-label="`Nome do grupo ${gi + 1}`" class="min-h-10 min-w-0 flex-1 basis-full rounded-md border-[1.5px] border-input bg-card px-3 font-semibold sm:basis-0" />
                                    <label class="flex items-center gap-1.5 text-sm"><input v-model="g.required" type="checkbox" class="size-4 accent-[hsl(var(--primary))]" />Obrigatório</label>
                                    <button type="button" class="rounded-md px-2 py-1 text-sm text-muted-foreground hover:bg-secondary" @click="form.option_groups.splice(gi, 1)">Remover grupo</button>
                                </div>
                                <p v-if="err(`option_groups.${gi}.name.pt`)" class="text-sm font-medium text-qm-danger">{{ err(`option_groups.${gi}.name.pt`) }}</p>
                                <div v-for="(o, oi) in g.options" :key="oi" class="grid grid-cols-[minmax(0,1fr)_88px_40px] items-center gap-2">
                                    <input v-model="o.name[lang]" maxlength="40" :placeholder="lang !== 'pt' ? o.name.pt : 'Opção'" :aria-label="`Opção ${oi + 1}`" class="min-h-10 rounded-md border-[1.5px] border-input bg-card px-3" />
                                    <div class="relative">
                                        <input v-model="o.extra" inputmode="decimal" placeholder="0,00" :aria-label="`Preço extra da opção ${oi + 1}`" class="min-h-10 w-full rounded-md border-[1.5px] border-input bg-card pl-2 pr-6 text-right tabular-nums" />
                                        <span class="absolute right-2 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">€</span>
                                    </div>
                                    <button type="button" class="grid size-10 place-items-center rounded-md text-muted-foreground hover:bg-secondary" :aria-label="`Remover opção ${oi + 1}`" :disabled="g.options.length === 1" @click="g.options.splice(oi, 1)">✕</button>
                                    <p v-if="err(`option_groups.${gi}.options.${oi}.name.pt`) || err(`option_groups.${gi}.options.${oi}.extra`)" class="col-span-3 text-sm font-medium text-qm-danger">
                                        {{ err(`option_groups.${gi}.options.${oi}.name.pt`) || err(`option_groups.${gi}.options.${oi}.extra`) }}
                                    </p>
                                </div>
                                <button type="button" class="justify-self-start text-sm font-semibold" @click="addOption(g)">+ Opção</button>
                            </div>
                            <button v-if="form.option_groups.length < 5" type="button" class="justify-self-start rounded-md px-3 py-2 text-sm font-semibold ring-[1.5px] ring-inset ring-border" @click="addGroup">+ Grupo de opções</button>
                        </section>
                    </fieldset>

                    <div v-if="canEdit" class="sticky bottom-0 -mx-5 -mb-5 flex flex-wrap items-center justify-between gap-3 rounded-b-xl border-t border-border bg-card px-5 py-3 md:-mx-6 md:-mb-6 md:px-6">
                        <div class="flex items-center gap-3">
                            <span class="text-sm" :class="form.isDirty ? 'font-semibold text-qm-accent-text' : 'text-muted-foreground'">{{ form.isDirty ? 'Alterações por guardar' : 'Tudo guardado' }}</span>
                            <button
                                type="button"
                                class="rounded-md px-3 py-1.5 text-sm font-semibold"
                                :class="confirmingDelete ? 'bg-qm-danger-soft text-qm-danger ring-1 ring-inset ring-qm-danger' : 'text-muted-foreground hover:text-qm-danger'"
                                @click="destroy"
                            >
                                {{ confirmingDelete ? 'Confirmar: apagar este prato' : 'Apagar prato' }}
                            </button>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="rounded-md px-4 py-2.5 font-semibold disabled:opacity-40" :disabled="!form.isDirty || form.processing" @click="discard">Descartar</button>
                            <button type="submit" class="rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing">{{ form.processing ? 'A guardar…' : 'Guardar alterações' }}</button>
                        </div>
                    </div>
                </form>
                <p v-else class="rounded-xl border-[1.5px] border-dashed border-border p-8 text-center text-muted-foreground">Ainda não há pratos. Use "+ Prato" numa categoria para começar.</p>

                <!-- Como o cliente vê -->
                <aside v-if="selected" class="grid gap-4 lg:col-start-2 2xl:col-start-auto 2xl:sticky 2xl:top-4" aria-label="Pré-visualização">
                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Como o cliente vê · {{ lang.toUpperCase() }}</span>
                    <div class="grid gap-2.5 rounded-xl bg-background p-4 ring-1 ring-inset ring-border">
                        <span class="font-mono text-[11px] uppercase tracking-wider text-muted-foreground">Moderno</span>
                        <div class="grid gap-3.5 rounded-xl bg-card p-3.5 ring-1 ring-inset ring-border" :class="selected.photo_url ? 'grid-cols-[1fr_auto]' : 'grid-cols-1'">
                            <div class="grid min-w-0 content-start gap-1.5">
                                <span v-if="form.sold_out" class="justify-self-start rounded-full bg-qm-danger-soft px-2 py-1 font-mono text-[11px] uppercase tracking-wider text-qm-danger">Esgotado</span>
                                <span v-else-if="form.tag" class="justify-self-start rounded-full bg-qm-accent-soft px-2 py-1 font-mono text-[11px] uppercase tracking-wider text-qm-accent-text">{{ TAG_PT[form.tag] }}</span>
                                <b :class="form.sold_out && 'text-muted-foreground'">{{ pv.name }}</b>
                                <span v-if="pv.desc" class="break-words text-[13px] text-muted-foreground">{{ pv.desc }}</span>
                                <b class="tabular-nums">{{ pv.price }}</b>
                            </div>
                            <div v-if="selected.photo_url" class="size-20 rounded-md bg-cover bg-center" :style="`background-image:url(${selected.photo_url})`"></div>
                        </div>
                    </div>
                    <div class="grid gap-2.5 rounded-xl bg-background p-4 ring-1 ring-inset ring-border">
                        <span class="font-mono text-[11px] uppercase tracking-wider text-muted-foreground">Minimal café</span>
                        <div class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-0.5 border-b border-border py-3">
                            <b :class="form.sold_out && 'text-muted-foreground line-through'">{{ pv.name }}</b>
                            <span class="row-span-2 font-semibold tabular-nums">{{ pv.price }}</span>
                            <span v-if="pv.desc" class="break-words text-xs text-muted-foreground">{{ pv.desc }}</span>
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ pv.missing ? 'Sem tradução: os clientes com o telemóvel neste idioma veem o texto em português.' : 'Pré-visualização do rascunho. Os clientes só veem depois de guardar.' }}
                    </p>
                </aside>
            </div>

            <div v-if="notice" role="status" class="fixed bottom-6 left-1/2 z-50 max-w-[min(480px,calc(100%-32px))] -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg" :class="notice.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'">
                {{ notice.text }}
            </div>
        </div>
    </AppLayout>
</template>
