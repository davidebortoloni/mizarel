<script setup>
// The projects: where each one stands, and a new one for whoever writes.
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import { STATUSES } from '../../lib/format.js';
import { t } from '../../lib/i18n.js';

defineProps({ projects: Array, scopes: Array, archived: Boolean, archivedCount: Number });
const canWrite = computed(() => !!usePage().props.auth.user?.canWrite);

const SHOWN = ['todo', 'doing', 'review', 'done'];
const adding = ref(false);
const form = useForm({ key: '', name: '', description: '', scope: 'general' });
const keyTouched = ref(false);

// A key out of the name («New website» → «NW», «Website» → «WEB»), until one writes their own.
function suggest() {
    if (keyTouched.value) return;
    const words = form.name.normalize('NFD').replace(/[^A-Za-z0-9 ]/g, '').trim().split(/\s+/).filter(Boolean);
    form.key = (words.length > 1 ? words.map((w) => w[0]).join('').slice(0, 5) : (words[0] ?? '').slice(0, 3)).toUpperCase();
}
</script>

<template>
    <Head :title="t('Projects')" />

    <div class="head">
        <div>
            <h1>{{ t('Projects') }}</h1>
            <p class="lead">{{ t('The work of the team, on boards that people and agents move together. Each project uses the memory of a scope: when it ends it is archived, and what the team learned stays.') }}</p>
        </div>
        <div v-if="canWrite" class="actions">
            <button type="button" :class="['btn', { primary: !adding }]" @click="adding = !adding"><Icon :name="adding ? 'x' : 'plus'" size="sm" /> {{ adding ? t('Cancel') : t('New project') }}</button>
        </div>
    </div>

    <form v-if="adding" class="card pad" style="margin-bottom: 22px" @submit.prevent="form.post('/projects')">
        <div class="grid-3">
            <div class="field"><label for="name">{{ t('Name') }}</label><input id="name" v-model="form.name" class="input" type="text" required maxlength="120" autofocus @input="suggest"></div>
            <div class="field">
                <label for="key">{{ t('Key') }}</label>
                <input id="key" v-model="form.key" class="input mono" type="text" required pattern="[A-Za-z][A-Za-z0-9]{1,9}" maxlength="10" style="text-transform: uppercase" @input="keyTouched = true">
                <div class="hint">{{ t('It starts the address of every task (:example) and cannot be changed.', { example: `${(form.key || 'WEB').toUpperCase()}-12` }) }}</div>
            </div>
            <div class="field">
                <label for="scope">{{ t('Memory scope') }}</label>
                <select id="scope" v-model="form.scope" class="input"><option v-for="s in scopes" :key="s.key" :value="s.key">{{ s.nested ? '↳ ' : '' }}{{ s.name }}</option></select>
            </div>
        </div>
        <div class="field"><label for="description">{{ t('Description') }}</label><input id="description" v-model="form.description" class="input" type="text" required maxlength="300"></div>
        <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="plus" size="sm" /> {{ t('Create the project') }}</button>
    </form>

    <nav v-if="archivedCount || archived" class="tabs">
        <Link href="/projects" :class="{ on: !archived }">{{ t('Active') }}</Link>
        <Link href="/projects?archived=1" :class="{ on: archived }">{{ t('Archived') }} <span class="count">{{ archivedCount }}</span></Link>
    </nav>

    <div v-if="projects.length" class="projects">
        <Link v-for="project in projects" :key="project.key" class="card project-card" :href="`/projects/${project.key}`">
            <div class="top"><span class="addr"><b>{{ project.key }}</b></span><span class="chip"><Icon name="book" size="sm" /> {{ project.scopeName }}</span></div>
            <h2>{{ project.name }}</h2>
            <p>{{ project.description }}</p>
            <div class="counts">
                <span v-for="status in SHOWN.filter((s) => project.counts[s])" :key="status" :class="['status', status]"><b>{{ project.counts[status] }}</b> {{ STATUSES[status] }}</span>
            </div>
        </Link>
    </div>
    <div v-else class="card empty">
        <Icon name="board" />
        <div>{{ archived ? t('No archived projects.') : t('No projects yet.') }}</div>
        <p v-if="canWrite && !archived" class="hint">{{ t('Create one here, or ask your agent: “create a project in Mizarel for…”.') }}</p>
    </div>
</template>
