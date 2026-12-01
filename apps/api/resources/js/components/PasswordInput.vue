<script setup lang="ts">
// Campo de palavra-passe com "Mostrar" (em vez de pedir para a escrever duas vezes).
import { Input } from '@/components/ui/input';
import { ref } from 'vue';

const model = defineModel<string>({ required: true });
defineProps<{ id: string; autocomplete: string; placeholder?: string; autofocus?: boolean; describedby?: string }>();
const visible = ref(false);
</script>

<template>
    <div class="relative">
        <Input
            :id="id"
            v-model="model"
            :type="visible ? 'text' : 'password'"
            required
            :autocomplete="autocomplete"
            :autofocus="autofocus"
            :placeholder="placeholder"
            :aria-describedby="describedby"
            class="pr-20"
        />
        <button
            type="button"
            class="absolute inset-y-0 right-0 px-3 text-sm font-semibold text-muted-foreground hover:text-foreground"
            :aria-pressed="visible"
            :aria-controls="id"
            @click="visible = !visible"
        >
            {{ visible ? 'Esconder' : 'Mostrar' }}
        </button>
    </div>
</template>
