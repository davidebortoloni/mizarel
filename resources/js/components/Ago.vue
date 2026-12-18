<script setup>
// A date said the way people say it («3 hours ago», «yesterday»), the exact one on hover.
import { ago, fullDate } from '../lib/format.js';

defineProps({ at: { type: String, default: null } });
</script>

<template>
    <time v-if="at" :datetime="at" :title="fullDate(at)">{{ ago(at) }}</time>
</template>
