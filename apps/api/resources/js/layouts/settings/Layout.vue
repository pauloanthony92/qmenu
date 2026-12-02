<script setup lang="ts">
// Definições da conta: perfil, palavra-passe e aparência do painel.
import { Link, usePage } from '@inertiajs/vue3';
import { KeyRound, Palette, UserRound } from 'lucide-vue-next';

const page = usePage();
const items = [
    { title: 'Perfil', description: 'Nome e email', href: '/settings/profile', icon: UserRound },
    { title: 'Palavra-passe', description: 'Mudar a palavra-passe', href: '/settings/password', icon: KeyRound },
    { title: 'Aparência do painel', description: 'Claro, escuro ou automático', href: '/settings/appearance', icon: Palette },
] as const;
const active = (href: string) => page.url.startsWith(href);
</script>

<template>
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <header class="border-b border-border pb-4">
            <h1 class="font-display text-[26px] font-bold tracking-tight">Definições</h1>
            <p class="text-muted-foreground">A sua conta pessoal. As definições do restaurante estão no menu lateral.</p>
        </header>

        <div class="flex flex-col gap-6 lg:flex-row lg:gap-10">
            <nav aria-label="Definições" class="flex gap-2 overflow-x-auto lg:w-64 lg:flex-none lg:flex-col lg:overflow-visible">
                <Link
                    v-for="item in items"
                    :key="item.href"
                    :href="item.href"
                    :aria-current="active(item.href) ? 'page' : undefined"
                    class="flex min-h-12 flex-none items-center gap-3 rounded-lg px-3 py-2 ring-1 ring-inset ring-transparent hover:bg-secondary aria-[current=page]:bg-card aria-[current=page]:ring-border"
                >
                    <component :is="item.icon" class="size-5 flex-none text-muted-foreground" aria-hidden="true" />
                    <span class="grid">
                        <span class="font-semibold">{{ item.title }}</span>
                        <span class="hidden text-xs text-muted-foreground lg:block">{{ item.description }}</span>
                    </span>
                </Link>
            </nav>

            <div class="grid max-w-2xl flex-1 content-start gap-6">
                <slot />
            </div>
        </div>
    </div>
</template>
