<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import DocumentRow from '../../components/DocumentRow.vue';
import { childrenOf, familyOf, topScopes } from '../../lib/scopes.js';

const props = defineProps({ documents: Array, filters: Object });
const page = usePage();
const scopes = computed(() => page.props.navScopes ?? []);
const user = computed(() => page.props.auth.user);
const current = computed(() => scopes.value.find((s) => s.key === props.filters.scope) ?? null);
const family = computed(() => familyOf(scopes.value, current.value?.key));
const subScopes = computed(() => childrenOf(scopes.value, family.value));

const form = reactive({ ...props.filters });
watch(() => props.filters, (value) => Object.assign(form, value));

function apply(changes = {}) {
    Object.assign(form, changes);
    const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== false && v !== null));
    if (query.archived) query.archived = 1;
    router.get('/documents', query, { preserveState: true, preserveScroll: true, replace: true });
}

let timer;
function typed() {
    clearTimeout(timer);
    timer = setTimeout(() => apply(), 300);
}

const withScope = (path) => (current.value ? `${path}${path.includes('?') ? '&' : '?'}scope=${current.value.key}` : path);
</script>

<template>
    <Head :title="t('Documents')" />

    <div class="head">
        <div>
            <h1>{{ t('Documents') }}</h1>
            <p class="lead">{{ t('Long texts and files: analyses, specs, procedures, handovers. From PDF and Word files the agents read the extracted text.') }}</p>
        </div>
        <div v-if="user?.canWrite" class="actions">
            <Link class="btn primary" :href="withScope('/documents/new')"><Icon name="edit" size="sm" /> {{ t('Write') }}</Link>
            <Link class="btn" :href="withScope('/documents/new?mode=file')"><Icon name="upload" size="sm" /> {{ t('Upload a file') }}</Link>
        </div>
    </div>

    <nav class="tabs">
        <a href="#" :class="{ on: !current }" @click.prevent="apply({ scope: '' })">{{ t('All documents') }}</a>
        <a v-for="scope in topScopes(scopes)" :key="scope.key" href="#" :class="{ on: family === scope.key }" @click.prevent="apply({ scope: scope.key })">
            {{ scope.name }} <span class="count">{{ scope.documents }}</span>
        </a>
    </nav>
    <nav v-if="subScopes.length" class="tabs sub-tabs">
        <a href="#" :class="{ on: current?.key === family }" @click.prevent="apply({ scope: family })">{{ t('All') }}</a>
        <a v-for="scope in subScopes" :key="scope.key" href="#" :class="{ on: current?.key === scope.key }" @click.prevent="apply({ scope: scope.key })">
            {{ scope.name }} <span class="count">{{ scope.documents }}</span>
        </a>
    </nav>

    <form class="filters" @submit.prevent="apply()">
        <div class="grow">
            <Icon name="search" size="sm" />
            <input v-model="form.q" class="input" type="search" :placeholder="t('Search the title and the text')" @input="typed">
        </div>
        <label class="check"><input v-model="form.archived" type="checkbox" @change="apply()"> {{ t('Archived documents') }}</label>
    </form>

    <div v-if="!documents.length" class="card empty"><Icon name="file" /><div>{{ current ? t('No documents in :scope.', { scope: current.name }) : t('No documents.') }}</div></div>
    <div v-else class="card list"><DocumentRow v-for="document in documents" :key="document.id" :document="document" /></div>
</template>
