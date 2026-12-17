<script setup>
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import EntryRow from '../components/EntryRow.vue';
import DocumentRow from '../components/DocumentRow.vue';

const props = defineProps({ q: String, entries: Array, documents: Array });
const text = ref(props.q);
watch(() => props.q, (value) => (text.value = value));

const search = () => router.get('/cerca', text.value.trim() ? { q: text.value.trim() } : {}, { preserveState: true });
</script>

<template>
    <Head :title="q ? `Cerca «${q}»` : 'Cerca'" />

    <div class="head">
        <div>
            <h1>Cerca</h1>
            <p class="lead">Nelle voci e nei documenti: nomi, descrizioni e testo, compreso quello estratto dai PDF e dai Word. Un indirizzo esatto, come <span class="addr">comune/stile-codice</span>, porta dritto alla voce.</p>
        </div>
    </div>

    <form class="big-search" role="search" style="max-width: none; margin-bottom: 24px" @submit.prevent="search">
        <Icon name="search" />
        <input v-model="text" type="search" placeholder="Cosa cerchi?" autofocus>
    </form>

    <template v-if="q">
        <div v-if="!entries.length && !documents.length" class="card empty"><Icon name="search" /><div>Niente per «{{ q }}». Prova con meno parole o con un'altra forma.</div></div>

        <template v-if="entries.length">
            <h2 class="section"><Icon name="book" size="sm" /> Voci <span style="font-weight: 500">({{ entries.length }})</span></h2>
            <div class="card list"><EntryRow v-for="entry in entries" :key="entry.id" :entry="entry" /></div>
        </template>

        <template v-if="documents.length">
            <h2 class="section"><Icon name="file" size="sm" /> Documenti <span style="font-weight: 500">({{ documents.length }})</span></h2>
            <div class="card list"><DocumentRow v-for="document in documents" :key="document.id" :document="document" /></div>
        </template>
    </template>
</template>
