<script setup>
// A button that copies a text and says «Copiato» for a moment.
import { ref } from 'vue';
import { copy } from '../lib/format.js';

const props = defineProps({ text: { type: String, required: true }, label: { type: String, default: 'Copia' } });
const done = ref(false);

async function run() {
    await copy(props.text);
    done.value = true;
    setTimeout(() => (done.value = false), 1400);
}
</script>

<template>
    <button type="button" :class="['copy-code', { done }]" @click="run">{{ done ? 'Copiato' : label }}</button>
</template>
