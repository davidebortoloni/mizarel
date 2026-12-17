<script setup>
import { Link } from '@inertiajs/vue3';
import Ago from './Ago.vue';
import Author from './Author.vue';
import { fileSize } from '../lib/format.js';

defineProps({ document: { type: Object, required: true } });
</script>

<template>
    <Link class="item" :href="`/documenti/${document.scope}/${document.slug}`">
        <div class="t">{{ document.title }}</div>
        <div class="s">
            <span class="addr">{{ document.scope }}/<b>{{ document.slug }}</b></span>
            <span class="chip">{{ document.extension }}</span>
            <span v-if="document.repo" :class="['chip', 'nature', document.repo.nature ?? 'other']" :title="`Dal repository ${document.repo.name}`">{{ document.repo.natureLabel }} · {{ document.repo.name }}</span>
            <span v-else-if="document.kind === 'file' && document.size">{{ fileSize(document.size) }}</span>
            <span v-if="document.archivedAt" class="chip archived">archiviato</span>
            <span>{{ document.description }}</span>
        </div>
        <div v-if="document.snippet" class="snippet" v-html="document.snippet"></div>
        <div class="r">
            <Ago :at="document.updatedAt" /><br>
            <Author :author="document.author" />
        </div>
    </Link>
</template>
