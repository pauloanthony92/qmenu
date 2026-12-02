<script setup lang="ts">
// Definições · Aparência do painel: claro, escuro ou automático (só neste aparelho).
import { useAppearance } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Monitor, Moon, Sun } from 'lucide-vue-next';

const { appearance, updateAppearance } = useAppearance();
const options = [
    { value: 'light', icon: Sun, label: 'Claro', hint: 'Fundo creme, bom para salas com luz' },
    { value: 'dark', icon: Moon, label: 'Escuro', hint: 'Cansa menos a vista à noite e na cozinha' },
    { value: 'system', icon: Monitor, label: 'Automático', hint: 'Segue o modo do telemóvel ou do computador' },
] as const;
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: 'Definições', href: '/settings/profile' }, { title: 'Aparência do painel', href: '/settings/appearance' }]">
        <Head title="Aparência do painel" />

        <SettingsLayout>
            <section class="grid gap-5 rounded-xl bg-card p-5 ring-1 ring-inset ring-border" aria-labelledby="tema-titulo">
                <header class="grid gap-1">
                    <h2 id="tema-titulo" class="text-lg font-bold">Aparência do painel</h2>
                    <p class="text-sm text-muted-foreground">
                        Só muda o painel neste aparelho. As cores do menu dos clientes estão em
                        <Link href="/aparencia" class="font-semibold underline underline-offset-4">Aparência</Link>.
                    </p>
                </header>
                <div class="grid gap-3 sm:grid-cols-3" role="radiogroup" aria-labelledby="tema-titulo">
                    <button
                        v-for="o in options"
                        :key="o.value"
                        type="button"
                        role="radio"
                        :aria-checked="appearance === o.value"
                        class="grid min-h-24 content-start gap-2 rounded-lg p-4 text-left ring-1 ring-inset ring-border hover:bg-secondary aria-checked:ring-2 aria-checked:ring-primary"
                        @click="updateAppearance(o.value)"
                    >
                        <component :is="o.icon" class="size-6" aria-hidden="true" />
                        <span class="font-semibold">{{ o.label }}</span>
                        <span class="text-sm text-muted-foreground">{{ o.hint }}</span>
                    </button>
                </div>
            </section>
        </SettingsLayout>
    </AppLayout>
</template>
