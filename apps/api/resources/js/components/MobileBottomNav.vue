<script setup lang="ts">
// Menu inferior do painel no telemóvel: o essencial do serviço à mão; "Mais" abre o menu lateral.
import { useSidebar } from '@/components/ui/sidebar';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, ChefHat, LayoutGrid, Menu } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();
const { setOpenMobile } = useSidebar();
const calls = computed(() => Number(page.props.waiter_calls ?? 0));
const items = [
    { title: 'Sala', href: '/pedidos/sala', icon: LayoutGrid },
    { title: 'Cozinha', href: '/pedidos/cozinha', icon: ChefHat },
    { title: 'Menu', href: '/menu', icon: BookOpen },
] as const;
const active = (href: string) => page.url.startsWith(href);
</script>

<template>
    <nav
        v-if="page.props.restaurant"
        aria-label="Navegação rápida"
        class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-4 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
    >
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="relative flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs font-semibold"
            :class="active(item.href) ? 'text-primary' : 'text-muted-foreground'"
            :aria-current="active(item.href) ? 'page' : undefined"
        >
            <component :is="item.icon" class="size-5" aria-hidden="true" />
            {{ item.title }}
            <span
                v-if="item.href === '/pedidos/sala' && calls"
                class="absolute top-1.5 left-1/2 ml-2 grid min-w-5 place-items-center rounded-full bg-qm-accent px-1 text-[11px] leading-5 text-qm-on-accent"
                :aria-label="calls === 1 ? '1 chamada por atender' : `${calls} chamadas por atender`"
                >{{ calls }}</span
            >
        </Link>
        <button type="button" class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs font-semibold text-muted-foreground" @click="setOpenMobile(true)">
            <Menu class="size-5" aria-hidden="true" />
            Mais
        </button>
    </nav>
</template>
