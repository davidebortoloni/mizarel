<script setup>
// The scopes: everyone sees them, whoever writes creates, describes, nests and removes them (to reorganize the entries).
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import { plural } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const props = defineProps({ scopes: Array });
const canWrite = computed(() => !!usePage().props.auth.user?.canWrite);

const FIELDS = ['name', 'description', 'position', 'parent'];
const rows = reactive({});
watch(() => props.scopes, (scopes) => {
    scopes.forEach((s) => (rows[s.id] = Object.fromEntries(FIELDS.map((k) => [k, s[k]]))));
}, { immediate: true });

// One level only: a parent is a top scope other than `general`, and a scope with sub-scopes stays on top.
const parents = (scope) => props.scopes.filter((s) => !s.parent && s.key !== 'general' && s.key !== scope?.key);
const canNest = (scope) => scope.key !== 'general' && scope.children_count === 0;

const dirty = (scope) => FIELDS.some((k) => String(rows[scope.id][k] ?? '') !== String(scope[k] ?? ''));
const save = (scope) => router.put(`/scopes/${scope.id}`, rows[scope.id], { preserveScroll: true });
const empty = (scope) => scope.entries_count + scope.documents_count === 0 && scope.children_count === 0;

function remove(scope) {
    if (!confirm(t('Remove the scope :key? It is empty: nothing is lost.', { key: scope.key }))) return;
    router.delete(`/scopes/${scope.id}`, { preserveScroll: true });
}

const form = useForm({ key: '', name: '', description: '', position: 100, parent: '' });
const add = () => form.post('/scopes', { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <Head :title="t('Scopes')" />

    <div class="head">
        <div>
            <h1>{{ t('Scopes') }}</h1>
            <p class="lead">
                {{ t('Every entry and every document lives in a scope:') }} <span class="addr">general</span> {{ t('for what applies everywhere, then one per project.') }}
                {{ t('A scope can sit under another one (one level only): the parent holds what applies to all its sub-scopes, and its page also shows their entries.') }}
                {{ t('The key cannot be changed, because it is part of the addresses: to rename a scope, create the new one, move the entries into it (from their page or with your agent) and remove the empty one.') }}
            </p>
        </div>
    </div>

    <div class="card list">
        <div v-for="scope in scopes" :key="scope.id" class="item" :style="{ gridTemplateColumns: '170px minmax(0, 1fr) auto', alignItems: 'center', paddingLeft: scope.parent ? '40px' : undefined }">
            <div>
                <Link class="addr" style="color: var(--accent)" :href="`/entries?scope=${scope.key}`">{{ scope.parent ? '↳ ' : '' }}{{ scope.key }}/</Link>
                <div class="hint" style="margin-top: 2px">{{ plural(scope.entries_count, t('entry'), t('entries')) }} · {{ plural(scope.documents_count, t('document'), t('documents')) }}<template v-if="scope.children_count"> · {{ plural(scope.children_count, t('sub-scope'), t('sub-scopes')) }}</template></div>
            </div>
            <div v-if="canWrite" style="display: grid; grid-template-columns: minmax(0, 1fr) 160px 80px; gap: 8px">
                <input v-model="rows[scope.id].name" class="input" type="text" required :aria-label="t('Name')">
                <select v-model="rows[scope.id].parent" class="input" :disabled="!canNest(scope)" :aria-label="t('Under the scope')" :title="canNest(scope) ? t('Which scope it sits under') : t('It has sub-scopes, or it is general: it stays at the top level')">
                    <option value="">{{ t('Top level') }}</option>
                    <option v-for="p in parents(scope)" :key="p.key" :value="p.key">{{ t('under :scope', { scope: p.key }) }}</option>
                </select>
                <input v-model="rows[scope.id].position" class="input" type="number" min="0" :title="t('Order')" :aria-label="t('Order')">
                <input v-model="rows[scope.id].description" class="input" type="text" required style="grid-column: 1 / -1" :aria-label="t('Description')">
            </div>
            <div v-else>
                <strong>{{ scope.name }}</strong>
                <div class="hint" style="margin-top: 2px">{{ scope.description }}</div>
            </div>
            <div v-if="canWrite" class="actions">
                <button type="button" :class="['btn', 'sm', { primary: dirty(scope) }]" :disabled="!dirty(scope)" @click="save(scope)">{{ t('Save') }}</button>
                <button v-if="empty(scope) && scope.key !== 'general'" type="button" class="btn sm ghost" :title="t('The scope is empty')" @click="remove(scope)"><Icon name="x" size="sm" /> {{ t('Remove') }}</button>
            </div>
        </div>
    </div>

    <template v-if="canWrite">
        <h2 class="section"><Icon name="plus" size="sm" /> {{ t('New scope') }}</h2>
        <form class="card pad" @submit.prevent="add">
            <div class="grid-3">
                <div class="field"><label for="key">{{ t('Key') }}</label><input id="key" v-model="form.key" class="input mono" type="text" required pattern="[a-z0-9][a-z0-9\-]*" :placeholder="t('for example backend')"></div>
                <div class="field"><label for="name">{{ t('Name') }}</label><input id="name" v-model="form.name" class="input" type="text" required></div>
                <div class="field">
                    <label for="parent">{{ t('Under the scope') }}</label>
                    <select id="parent" v-model="form.parent" class="input">
                        <option value="">{{ t('None, top level') }}</option>
                        <option v-for="p in parents(null)" :key="p.key" :value="p.key">{{ p.key }}</option>
                    </select>
                </div>
            </div>
            <div class="grid-3">
                <div class="field" style="grid-column: span 2"><label for="description">{{ t('Description') }}</label><input id="description" v-model="form.description" class="input" type="text" required></div>
                <div class="field"><label for="position">{{ t('Order') }}</label><input id="position" v-model="form.position" class="input" type="number" min="0"></div>
            </div>
            <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="plus" size="sm" /> {{ t('Create the scope') }}</button>
        </form>
    </template>
</template>
