<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <div v-show="message">
        <p class="text-sm font-medium text-qm-danger">
            {{ message }}
        </p>
    </div>
</template>
