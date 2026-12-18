<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import EntryRow from '../components/EntryRow.vue';
import DocumentRow from '../components/DocumentRow.vue';
import { t } from '../lib/i18n.js';

const props = defineProps({ q: String, entries: Array, documents: Array });
const text = ref(props.q);
watch(() => props.q, (value) => (text.value = value));

// The sentence around the example address, which keeps its own style.
const addressHint = computed(() => t('An exact address, like :address, takes you straight to the entry.').split(':address'));

const search = () => router.get('/search', text.value.trim() ? { q: text.value.trim() } : {}, { preserveState: true });
</script>

<template>
    <Head :title="q ? t('Search «:q»', { q }) : t('Search')" />

    <div class="head">
        <div>
            <h1>{{ t('Search') }}</h1>
            <p class="lead">{{ t('In entries and documents: names, descriptions and text, including the text extracted from PDF and Word files.') }} {{ addressHint[0] }}<span class="addr">general/code-style</span>{{ addressHint[1] }}</p>
        </div>
    </div>

    <form class="big-search" role="search" style="max-width: none; margin-bottom: 24px" @submit.prevent="search">
        <Icon name="search" />
        <input v-model="text" type="search" :placeholder="t('What are you looking for?')" autofocus>
    </form>

    <template v-if="q">
        <div v-if="!entries.length && !documents.length" class="card empty"><Icon name="search" /><div>{{ t('Nothing for «:q». Try fewer words or a different form.', { q }) }}</div></div>

        <template v-if="entries.length">
            <h2 class="section"><Icon name="book" size="sm" /> {{ t('Entries') }} <span style="font-weight: 500">({{ entries.length }})</span></h2>
            <div class="card list"><EntryRow v-for="entry in entries" :key="entry.id" :entry="entry" /></div>
        </template>

        <template v-if="documents.length">
            <h2 class="section"><Icon name="file" size="sm" /> {{ t('Documents') }} <span style="font-weight: 500">({{ documents.length }})</span></h2>
            <div class="card list"><DocumentRow v-for="document in documents" :key="document.id" :document="document" /></div>
        </template>
    </template>
</template>
