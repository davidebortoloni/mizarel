<script setup>
// Who wrote something: the person, with a robot chip when their agent did it.
import Icon from './Icon.vue';

defineProps({ author: { type: Object, required: true } });
</script>

<template>
    <span v-if="author.agent" class="chip agent" :title="author.signature"><Icon name="bot" size="sm" /> {{ author.name }}</span>
    <span v-else>{{ author.name }}</span>
</template>
