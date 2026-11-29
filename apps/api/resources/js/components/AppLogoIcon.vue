<script setup lang="ts">
// Símbolo QMenu: o marcador de canto do código QR com a cauda em terracota (branding/logo/qmenu-simbolo.svg).
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
const maskId = `qm-cut-${Math.random().toString(36).slice(2, 8)}`;
</script>

<template>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" :class="className" v-bind="$attrs" aria-hidden="true">
        <defs>
            <mask :id="maskId" maskUnits="userSpaceOnUse" x="0" y="0" width="64" height="64">
                <rect width="64" height="64" fill="#fff" />
                <line x1="37" y1="37" x2="62" y2="62" stroke="#000" stroke-width="15" stroke-linecap="round" />
            </mask>
        </defs>
        <rect x="6" y="6" width="46" height="46" rx="15" fill="none" stroke="currentColor" stroke-width="8" :mask="`url(#${maskId})`" />
        <rect x="21" y="21" width="16" height="16" rx="5" fill="currentColor" stroke="none" />
        <line x1="44" y1="44" x2="56" y2="56" stroke="#D97736" stroke-width="8" stroke-linecap="round" />
    </svg>
</template>
