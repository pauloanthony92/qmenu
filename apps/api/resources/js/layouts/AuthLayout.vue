<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

defineProps<{
    title?: string;
    description?: string;
    step?: number;
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description" :step="step">
        <slot />
    </AuthLayout>
</template>
