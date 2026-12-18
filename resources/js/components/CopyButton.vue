<script setup>
// A button that copies a text and says «Copied» for a moment.
import { ref } from 'vue';
import { copy } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const props = defineProps({ text: { type: String, required: true }, label: { type: String, default: null } });
const done = ref(false);

async function run() {
    await copy(props.text);
    done.value = true;
    setTimeout(() => (done.value = false), 1400);
}
</script>

<template>
    <button type="button" :class="['copy-code', { done }]" @click="run">{{ done ? t('Copied') : (label ?? t('Copy')) }}</button>
</template>
