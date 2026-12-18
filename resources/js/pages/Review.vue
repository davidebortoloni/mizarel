<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Ago from '../components/Ago.vue';
import { TYPES } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const props = defineProps({ stale: Array, duplicates: Array, days: Object });
const user = computed(() => usePage().props.auth.user);

// The words around the date, which is its own component.
const lastTouched = computed(() => t('last touched :when').split(':when'));

const confirmEntry = (entry) => router.post(`/entries/${entry.scope}/${entry.name}/confirm`, {}, { preserveScroll: true });
function archive(entry) {
    if (!confirm(t('Archive :address? It stays readable and can be restored.', { address: entry.address }))) return;
    router.post(`/entries/${entry.scope}/${entry.name}/archive`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('To review')" />

    <div class="head">
        <div>
            <h1>{{ t('To review') }}</h1>
            <p class="lead">
                {{ t('A memory written by many people gets old: here are the entries nobody has touched in a while and the ones that seem to say the same thing.') }}
                {{ t('Project entries come back here after :project days, the others after :default.', { project: days.project, default: days.default }) }}
            </p>
        </div>
    </div>

    <h2 class="section" style="margin-top: 0"><Icon name="clock" size="sm" /> {{ t('Not touched in a while') }} <span style="font-weight: 500">({{ stale.length }})</span></h2>
    <div v-if="stale.length" class="card list">
        <div v-for="entry in stale" :key="entry.id" class="item" style="grid-template-columns: minmax(0, 1fr) auto">
            <Link :href="`/entries/${entry.scope}/${entry.name}`" class="t" style="color: var(--ink)">{{ entry.description }}</Link>
            <div class="s">
                <span class="addr">{{ entry.scope }}/<b>{{ entry.name }}</b></span>
                <span :class="['type', entry.type]">{{ TYPES[entry.type]?.label }}</span>
                <span>{{ lastTouched[0] }}<Ago :at="entry.lastSeen" />{{ lastTouched[1] }}</span>
            </div>
            <div v-if="user?.canWrite" class="actions" style="grid-row: 1 / span 2; grid-column: 2">
                <button type="button" class="btn sm" :title="t('The content is still true: it leaves this list')" @click="confirmEntry(entry)"><Icon name="check" size="sm" /> {{ t('Still valid') }}</button>
                <Link class="btn sm ghost" :href="`/entries/${entry.scope}/${entry.name}/edit`"><Icon name="edit" size="sm" /> {{ t('Update') }}</Link>
                <button type="button" class="btn sm ghost" @click="archive(entry)"><Icon name="archive" size="sm" /> {{ t('Archive') }}</button>
            </div>
        </div>
    </div>
    <div v-else class="card empty"><Icon name="check" /><div>{{ t('Nothing: every entry was written or confirmed recently.') }}</div></div>

    <h2 class="section"><Icon name="layers" size="sm" /> {{ t('Possible duplicates') }} <span style="font-weight: 500">({{ duplicates.length }})</span></h2>
    <p class="hint" style="margin-top: -4px">{{ t('Entries whose names or descriptions share almost all their words. If they really are the same thing: move the content into one and archive the other.') }}</p>
    <div v-if="duplicates.length" class="card list">
        <div v-for="(pair, i) in duplicates" :key="i" class="item" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: center">
            <Link :href="`/entries/${pair.a.scope}/${pair.a.name}`" style="color: inherit">
                <div class="t">{{ pair.a.description }}</div>
                <div class="addr">{{ pair.a.address }}</div>
            </Link>
            <Link :href="`/entries/${pair.b.scope}/${pair.b.name}`" style="color: inherit">
                <div class="t">{{ pair.b.description }}</div>
                <div class="addr">{{ pair.b.address }}</div>
            </Link>
            <span class="chip">{{ t(':score% in common', { score: pair.score }) }}</span>
        </div>
    </div>
    <div v-else class="card empty"><Icon name="check" /><div>{{ t('No duplicates in sight.') }}</div></div>
</template>
