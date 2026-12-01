<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

defineProps<{
    title?: string;
    description?: string;
    step?: number;
    wide?: boolean;
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description" :step="step" :wide="wide">
        <template v-if="$slots.aside" #aside><slot name="aside" /></template>
        <slot />
    </AuthLayout>
</template>
