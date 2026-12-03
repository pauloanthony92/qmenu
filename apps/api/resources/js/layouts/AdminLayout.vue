<script setup lang="ts">
// Layout da área do super admin: barra de topo própria, para nunca se confundir com o painel de um restaurante.
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

defineProps<{ title: string }>();
const page = usePage<SharedData>();
const links = [
    ['Resumo', '/admin'],
    ['Restaurantes', '/admin/restaurantes'],
    ['Apresentações', '/admin/pedidos'],
    ['Convites', '/admin/convites'],
    ['Registo de ações', '/admin/registo'],
    ['Equipa QMenu', '/admin/equipa'],
] as const;
const active = (href: string) => (href === '/admin' ? page.url === '/admin' || page.url.startsWith('/admin?') : page.url.startsWith(href));

const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
watch(
    () => page.props.flash,
    (f) => {
        const text = f?.error ?? f?.success;
        if (text) {
            notice.value = { type: f?.error ? 'error' : 'success', text };
            setTimeout(() => (notice.value = null), 5000);
        }
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <Head :title="`${title} · Admin QMenu`" />
    <div class="min-h-dvh bg-background text-foreground">
        <header class="sticky top-0 z-40 bg-primary text-primary-foreground">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 md:px-6">
                <span class="flex items-center gap-3"><img src="/images/qmenu-logo-branco.svg?v=2" alt="QMenu" width="98" height="24" class="h-6 w-auto" /><span class="rounded-full bg-white/15 px-2 py-0.5 font-mono text-[11px] uppercase tracking-wider">Admin</span></span>
                <nav class="flex flex-1 flex-wrap gap-1" aria-label="Admin">
                    <Link
                        v-for="[label, href] in links"
                        :key="href"
                        :href="href"
                        class="rounded-md px-3 py-1.5 text-sm font-semibold hover:bg-white/10"
                        :class="active(href) && 'bg-white/15'"
                        :aria-current="active(href) ? 'page' : undefined"
                        >{{ label }}</Link
                    >
                </nav>
                <Link href="/pedidos/sala" class="text-sm font-semibold underline">Voltar ao painel</Link>
            </div>
        </header>
        <main class="mx-auto grid max-w-6xl gap-6 p-4 md:p-6">
            <slot />
        </main>
        <div v-if="notice" role="status" class="fixed bottom-6 left-1/2 z-50 max-w-[min(520px,calc(100%-32px))] -translate-x-1/2 rounded-md px-4 py-3 font-medium shadow-lg" :class="notice.type === 'error' ? 'bg-qm-danger-soft text-qm-danger' : 'bg-foreground text-background'">
            {{ notice.text }}
        </div>
    </div>
</template>
