<script setup lang="ts">
// Aparência do site público, com pré-visualização ao lado (o site real, num telemóvel).
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { contrastRatio } from '../../../../../../packages/ui/src/contrast';

type Appearance = {
    template: 'moderno' | 'minimal';
    brand_primary: string;
    brand_accent: string;
    tagline: Record<string, string>;
    logo_url: string | null;
    cover_url: string | null;
    site_url: string;
    preview_url: string;
    published: boolean;
};
const props = defineProps<{ locales: string[]; appearance: Appearance }>();
const page = usePage<SharedData>();

const form = useForm({
    template: props.appearance.template,
    brand_primary: props.appearance.brand_primary,
    brand_accent: props.appearance.brand_accent,
    tagline: { pt: props.appearance.tagline.pt ?? '', en: props.appearance.tagline.en ?? '' },
});

const BACKGROUND = '#FFFFFF'; // fundo claro do menu dos clientes
const lowContrast = (c: string) => /^#[0-9a-f]{6}$/i.test(c) && contrastRatio(c, BACKGROUND) < 4.5;

// Recarrega a pré-visualização depois de cada gravação.
const frameKey = ref(0);
const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
watch(
    () => page.props.flash,
    (f) => {
        const text = f?.error ?? f?.success;
        if (text) {
            notice.value = { type: f?.error ? 'error' : 'success', text };
            frameKey.value++;
            setTimeout(() => (notice.value = null), 4000);
        }
    },
    { deep: true },
);
const previewSrc = computed(() => props.appearance.preview_url);

const save = () => form.put('/aparencia', { preserveScroll: true });
const confirmingUnpublish = ref(false);
function unpublish() {
    if (!confirmingUnpublish.value) {
        confirmingUnpublish.value = true;
        setTimeout(() => (confirmingUnpublish.value = false), 4000);
        return;
    }
    confirmingUnpublish.value = false;
    router.post('/despublicar', { confirm: 'sim' }, { preserveScroll: true });
}
const uploadError = ref<string | null>(null);
function upload(kind: 'logotipo' | 'capa', e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    router.post(`/aparencia/${kind}`, { image: file }, { forceFormData: true, preserveScroll: true, onError: (errs) => (uploadError.value = errs.image ?? null), onSuccess: () => (uploadError.value = null) });
}
</script>

<template>
    <Head title="Aparência" />
    <AppLayout :breadcrumbs="[{ title: 'Aparência', href: '/aparencia' }]">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                <div>
                    <h1 class="font-display text-[26px] font-bold tracking-tight">Aparência</h1>
                    <p class="text-muted-foreground">Como o seu menu aparece aos clientes.</p>
                </div>
                <a :href="appearance.published ? appearance.site_url : appearance.preview_url" target="_blank" rel="noopener" class="rounded-md px-3 py-2 text-sm font-semibold ring-[1.5px] ring-inset ring-border">
                    {{ appearance.published ? 'Ver menu público' : 'Abrir pré-visualização' }}
                </a>
            </header>

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
                <form class="grid gap-6 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" @submit.prevent="save">
                    <fieldset class="grid gap-2">
                        <legend class="mb-1.5 font-semibold">Template</legend>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 rounded-md p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary">
                                <span class="flex items-center gap-2"><input v-model="form.template" type="radio" value="moderno" class="size-4" /><b>Moderno</b></span>
                                <small class="text-muted-foreground">Fotos grandes, ideal para restaurantes.</small>
                            </label>
                            <label class="grid gap-1 rounded-md p-3 ring-1 ring-inset ring-border has-[:checked]:ring-2 has-[:checked]:ring-primary">
                                <span class="flex items-center gap-2"><input v-model="form.template" type="radio" value="minimal" class="size-4" /><b>Minimal café</b></span>
                                <small class="text-muted-foreground">Lista simples, ideal para cafés e pastelarias.</small>
                            </label>
                        </div>
                        <p v-if="form.errors.template" class="text-sm font-medium text-qm-danger">{{ form.errors.template }}</p>
                    </fieldset>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div v-for="[key, label] in [['brand_primary', 'Cor principal'], ['brand_accent', 'Cor de destaque']] as const" :key="key" class="grid gap-1.5">
                            <label :for="key" class="font-semibold">{{ label }}</label>
                            <div class="flex items-center gap-2">
                                <input v-model="form[key]" type="color" class="size-11 cursor-pointer rounded-md border-[1.5px] border-input bg-background p-1" :aria-label="`${label}, escolher`" />
                                <input :id="key" v-model="form[key]" maxlength="7" class="min-h-11 w-28 rounded-md border-[1.5px] border-input bg-background px-3 font-mono uppercase" />
                            </div>
                            <p v-if="form.errors[key]" class="text-sm font-medium text-qm-danger">{{ form.errors[key] }}</p>
                            <p v-else-if="key === 'brand_primary' && lowContrast(form[key])" class="text-sm text-qm-danger">Pouco contraste com o fundo: o texto pode ficar difícil de ler.</p>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <label for="frase-pt" class="font-semibold">Frase de apresentação</label>
                            <input id="frase-pt" v-model="form.tagline.pt" maxlength="80" placeholder="Ex.: Cozinha portuguesa" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        </div>
                        <div v-if="locales.includes('en')" class="grid gap-1.5">
                            <label for="frase-en" class="font-semibold">Em inglês</label>
                            <input id="frase-en" v-model="form.tagline.en" maxlength="80" placeholder="Ex.: Portuguese cooking" class="min-h-11 rounded-md border-[1.5px] border-input bg-background px-3" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <span class="font-semibold">Logótipo</span>
                            <img v-if="appearance.logo_url" :src="appearance.logo_url" alt="Logótipo atual" class="h-16 w-auto justify-self-start rounded bg-background object-contain p-1" />
                            <label class="cursor-pointer justify-self-start rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-secondary">
                                {{ appearance.logo_url ? 'Trocar logótipo' : 'Carregar logótipo' }}
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="upload('logotipo', $event)" />
                            </label>
                        </div>
                        <div class="grid gap-2">
                            <span class="font-semibold">Capa</span>
                            <img v-if="appearance.cover_url" :src="appearance.cover_url" alt="Capa atual" class="aspect-video h-16 w-auto justify-self-start rounded object-cover" />
                            <label class="cursor-pointer justify-self-start rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-inset ring-border hover:bg-secondary">
                                {{ appearance.cover_url ? 'Trocar capa' : 'Carregar capa' }}
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="upload('capa', $event)" />
                            </label>
                            <small class="text-muted-foreground">Uma foto da sala ou de um prato, na horizontal.</small>
                        </div>
                    </div>
                    <p v-if="uploadError" class="text-sm font-medium text-qm-danger">{{ uploadError }}</p>

                    <div class="flex items-center justify-end gap-3">
                        <button
                            v-if="appearance.published"
                            type="button"
                            class="mr-auto rounded-md px-3 py-1.5 text-sm font-semibold"
                            :class="confirmingUnpublish ? 'bg-qm-danger-soft text-qm-danger ring-1 ring-inset ring-qm-danger' : 'text-muted-foreground hover:text-qm-danger'"
                            @click="unpublish"
                        >
                            {{ confirmingUnpublish ? 'Confirmar: os clientes deixam de ver o menu' : 'Tirar o site do ar' }}
                        </button>
                        <span v-if="form.isDirty" class="text-sm text-muted-foreground">Alterações por guardar</span>
                        <button type="submit" class="rounded-md bg-primary px-4 py-2.5 font-semibold text-primary-foreground disabled:opacity-60" :disabled="form.processing">
                            {{ form.processing ? 'A guardar…' : 'Guardar aparência' }}
                        </button>
                    </div>
                </form>

                <aside class="grid justify-items-center gap-2 lg:sticky lg:top-4" aria-label="Pré-visualização">
                    <div class="overflow-hidden rounded-[28px] bg-foreground p-2 shadow-lg">
                        <iframe :key="frameKey" :src="previewSrc" title="Pré-visualização do menu" class="h-[700px] w-[360px] rounded-[20px] bg-background" />
                    </div>
                    <small class="text-muted-foreground">Mostra o que está guardado. Guarde para atualizar.</small>
                </aside>
            </div>

            <div v-if="notice" role="status" class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg" :class="notice.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'">
                {{ notice.text }}
            </div>
        </div>
    </AppLayout>
</template>
