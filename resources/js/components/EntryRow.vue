<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import Ago from './Ago.vue';
import Author from './Author.vue';
import { TYPES } from '../lib/format.js';

defineProps({ entry: { type: Object, required: true } });
</script>

<template>
    <Link class="item" :href="`/entries/${entry.scope}/${entry.name}`">
        <div class="t">{{ entry.description }}</div>
        <div class="s">
            <span class="addr">{{ entry.scope }}/<b>{{ entry.name }}</b></span>
            <span :class="['type', entry.type]">{{ TYPES[entry.type]?.label ?? entry.type }}</span>
            <span v-if="entry.always" class="chip always"><Icon name="star" size="sm" /> {{ t('always') }}</span>
            <span v-if="entry.archivedAt" class="chip archived">{{ t('in the archive') }}</span>
        </div>
        <!-- The passage comes from the server already escaped, with <mark> around the match. -->
        <div v-if="entry.snippet" class="snippet" v-html="entry.snippet"></div>
        <div class="r">
            <Ago :at="entry.updatedAt" /><br>
            <Author :author="entry.author" />
        </div>
    </Link>
</template>
