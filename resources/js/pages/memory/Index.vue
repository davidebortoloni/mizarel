<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import EntryRow from '../../components/EntryRow.vue';
import { TYPES, plural } from '../../lib/format.js';
import { childrenOf, familyOf, topScopes } from '../../lib/scopes.js';

const props = defineProps({ entries: Array, filters: Object, types: Array, authors: Array });
const page = usePage();
const scopes = computed(() => page.props.navScopes ?? []);
const user = computed(() => page.props.auth.user);
const current = computed(() => scopes.value.find((s) => s.key === props.filters.scope) ?? null);

const form = reactive({ ...props.filters });
watch(() => props.filters, (value) => Object.assign(form, value));

function apply(changes = {}) {
    Object.assign(form, changes);
    const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== false && v !== null));
    if (query.archived) query.archived = 1;
    router.get('/entries', query, { preserveState: true, preserveScroll: true, replace: true });
}

let timer;
function typed() {
    clearTimeout(timer);
    timer = setTimeout(() => apply(), 300);
}

const groups = computed(() => {
    const out = [];
    for (const entry of props.entries) {
        const last = out[out.length - 1];
        if (last && last.key === entry.scope) last.items.push(entry);
        else out.push({ key: entry.scope, name: entry.scopeName, items: [entry] });
    }
    return out;
});
// A parent counts its sub-scopes too, so the total adds up the top scopes only.
const total = computed(() => topScopes(scopes.value).reduce((n, s) => n + s.entries, 0));
const family = computed(() => familyOf(scopes.value, current.value?.key));
const subScopes = computed(() => childrenOf(scopes.value, family.value));
</script>

<template>
    <Head :title="current ? current.name : t('Entries')" />

    <div class="head">
        <div>
            <template v-if="current">
                <div class="crumbs"><Link href="/entries">{{ t('Entries') }}</Link><span class="sep">/</span><span class="addr">{{ current.key }}</span></div>
                <h1>{{ current.name }}</h1>
                <p class="lead">{{ current.description }}</p>
            </template>
            <template v-else>
                <h1>{{ t('Entries') }}</h1>
                <p class="lead">{{ t('One entry per fact: rules, decisions, state of the work, references and technical instructions. Each one is addressed as') }} <span class="addr">{{ t('scope/name') }}</span>.</p>
            </template>
        </div>
        <div v-if="user?.canWrite" class="actions">
            <Link class="btn primary" :href="current ? `/entries/new?scope=${current.key}` : '/entries/new'"><Icon name="plus" size="sm" /> {{ t('New entry') }}</Link>
        </div>
    </div>

    <nav class="tabs">
        <a href="#" :class="{ on: !current }" @click.prevent="apply({ scope: '' })">{{ t('All entries') }} <span class="count">{{ total }}</span></a>
        <a v-for="scope in topScopes(scopes)" :key="scope.key" href="#" :class="{ on: family === scope.key }" @click.prevent="apply({ scope: scope.key })">
            {{ scope.name }} <span class="count">{{ scope.entries }}</span>
        </a>
    </nav>
    <nav v-if="subScopes.length" class="tabs sub-tabs">
        <a href="#" :class="{ on: current?.key === family }" @click.prevent="apply({ scope: family })">{{ t('All') }}</a>
        <a v-for="scope in subScopes" :key="scope.key" href="#" :class="{ on: current?.key === scope.key }" @click.prevent="apply({ scope: scope.key })">
            {{ scope.name }} <span class="count">{{ scope.entries }}</span>
        </a>
    </nav>

    <form class="filters" @submit.prevent="apply()">
        <div class="grow">
            <Icon name="search" size="sm" />
            <input v-model="form.q" class="input" type="search" :placeholder="t('Filter by text, name or description')" @input="typed">
        </div>
        <select v-model="form.type" class="input" @change="apply()">
            <option value="">{{ t('All types') }}</option>
            <option v-for="type in types" :key="type" :value="type">{{ TYPES[type]?.label ?? type }}</option>
        </select>
        <select v-model="form.author_id" class="input" @change="apply()">
            <option value="">{{ t('All authors') }}</option>
            <option v-for="author in authors" :key="author.id" :value="String(author.id)">{{ author.name }}</option>
        </select>
        <label class="check"><input v-model="form.archived" type="checkbox" @change="apply()"> {{ t('Archived entries') }}</label>
    </form>

    <div v-if="!entries.length" class="card empty">
        <Icon name="book" />
        <div>{{ filters.q ? t('No entries match “:q”.', { q: filters.q }) : t('No entries here yet.') }}</div>
    </div>
    <!-- One scope, or a search (results by relevance): a single list. -->
    <div v-else-if="current || filters.q" class="card list">
        <EntryRow v-for="entry in entries" :key="entry.id" :entry="entry" />
    </div>
    <template v-else>
        <template v-for="group in groups" :key="group.key">
            <div class="group-title">
                <h3><a href="#" style="color: inherit" @click.prevent="apply({ scope: group.key })">{{ group.name }}</a></h3>
                <span class="addr">{{ group.key }}/</span>
                <span class="count">{{ plural(group.items.length, t('entry'), t('entries')) }}</span>
            </div>
            <div class="card list"><EntryRow v-for="entry in group.items" :key="entry.id" :entry="entry" /></div>
        </template>
    </template>
</template>
