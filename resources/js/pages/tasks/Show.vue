<script setup>
// A task: what has to be done, its story (notes and changes), and who has it.
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Ago from '../../components/Ago.vue';
import Author from '../../components/Author.vue';
import MarkdownEditor from '../../components/MarkdownEditor.vue';
import Prose from '../../components/Prose.vue';
import { STATUSES, copy, shortDate, taskEvent } from '../../lib/format.js';
import { t } from '../../lib/i18n.js';

const props = defineProps({ task: Object, events: Array, cites: Array, statuses: Array, people: Array });
const user = computed(() => usePage().props.auth.user);
const base = computed(() => `/tasks/${props.task.address}`);
const canWrite = computed(() => !!user.value?.canWrite && !props.task.archivedAt && !props.task.project.archivedAt);

// Whoever has the task may be writing notes right now.
usePoll(10000, { only: ['task', 'events', 'cites'] });

const change = (data) => router.put(base.value, data, { preserveScroll: true });

// The version is the one read when the form was opened: if someone changes the text meanwhile, saving says so.
const editing = ref(false);
const form = useForm({ title: '', description: '', version: 0 });

function edit() {
    Object.assign(form, { title: props.task.title, description: props.task.description, version: props.task.version });
    editing.value = true;
}

const save = () => form.put(base.value, { preserveScroll: true, onSuccess: () => (editing.value = false) });

const note = useForm({ text: '' });
const addNote = () => note.text.trim() && note.post(`${base.value}/notes`, { preserveScroll: true, onSuccess: () => note.reset() });

function archive(restore = false) {
    if (!restore && !confirm(t('Archive this task? It stays readable and can be restored.'))) return;
    router.post(`${base.value}/archive`, restore ? { restore: 1 } : {}, { preserveScroll: true });
}

const copied = ref(false);
async function copyAddress() {
    await copy(props.task.address);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1400);
}

// Someone who cannot take tasks any more may still be on a finished one: keep their name in the menu.
const choices = computed(() => {
    const now = props.task.assignee;
    return !now || props.people.some((p) => p.id === now.id) ? props.people : [...props.people, now];
});
</script>

<template>
    <Head :title="`${task.address} · ${task.title}`" />

    <div class="crumbs">
        <Link href="/projects">{{ t('Projects') }}</Link><span class="sep">/</span>
        <Link :href="`/projects/${task.project.key}`">{{ task.project.name }}</Link><span class="sep">/</span>
        <span>{{ task.address }}</span>
    </div>

    <div class="head">
        <div style="min-width: 0; flex: 1">
            <h1 :class="{ long: task.title.length > 70 }">{{ task.title }}</h1>
            <div class="actions" style="margin-top: 12px">
                <button type="button" :class="['copy-addr', { done: copied }]" :title="t('Copy the address')" @click="copyAddress"><span class="addr"><b>{{ task.address }}</b></span> <Icon :name="copied ? 'check' : 'copy'" size="sm" /></button>
                <span :class="['status', task.status]">{{ STATUSES[task.status] }}</span>
                <span v-if="task.archivedAt" class="chip archived">{{ t('archived on :date', { date: shortDate(task.archivedAt) }) }}</span>
            </div>
        </div>
        <div v-if="user?.canWrite && !task.project.archivedAt" class="actions">
            <button v-if="task.archivedAt" type="button" class="btn" @click="archive(true)"><Icon name="restore" size="sm" /> {{ t('Restore') }}</button>
            <template v-else-if="!editing">
                <button type="button" class="btn primary" @click="edit"><Icon name="edit" size="sm" /> {{ t('Edit') }}</button>
                <button type="button" class="btn ghost" @click="archive()"><Icon name="archive" size="sm" /> {{ t('Archive') }}</button>
            </template>
        </div>
    </div>

    <div class="with-rail">
        <div>
            <form v-if="editing" @submit.prevent="save">
                <div class="field"><label for="title">{{ t('Title') }}</label><input id="title" v-model="form.title" class="input" type="text" required maxlength="200"></div>
                <div class="task-editor"><MarkdownEditor v-model="form.description" :hint="t('Why, what is expected, how to know it is finished.')" @save="save" /></div>
                <div class="actions" style="margin-top: 14px">
                    <button type="submit" class="btn primary" :disabled="form.processing">{{ t('Save') }}</button>
                    <button type="button" class="btn ghost" @click="editing = false">{{ t('Cancel') }}</button>
                </div>
            </form>
            <Prose v-else-if="task.html" :html="task.html" />
            <div v-else class="card empty" style="padding: 30px 20px">{{ t('No description.') }}</div>

            <h2 class="section"><Icon name="history" size="sm" /> {{ t('Story') }}</h2>
            <div class="card pad">
                <ol class="timeline">
                    <li v-for="event in events" :key="event.id" :class="['tl', { now: event.event === 'note' }]">
                        <span class="dot"><Icon :name="taskEvent(event).icon" /></span>
                        <div class="what"><Author :author="event.author" /> {{ taskEvent(event).text }}</div>
                        <div class="when"><Ago :at="event.at" /></div>
                        <Prose v-if="event.html" class="task-note" bare :html="event.html" />
                        <details v-if="event.descriptionBefore">
                            <summary><Icon name="eye" size="sm" /> {{ t('The description before') }}</summary>
                            <Prose class="task-note" bare :html="event.descriptionBefore" />
                        </details>
                    </li>
                </ol>
                <form v-if="canWrite" class="note-form" @submit.prevent="addNote">
                    <textarea v-model="note.text" class="input" rows="3" :placeholder="t('A note for whoever continues: what is done, what is left, a question…')" :aria-label="t('Note')" @keydown.ctrl.enter="addNote" @keydown.meta.enter="addNote"></textarea>
                    <button type="submit" class="btn" :disabled="note.processing || !note.text.trim()"><Icon name="note" size="sm" /> {{ t('Add the note') }}</button>
                </form>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="field">
                    <label for="status">{{ t('Status') }}</label>
                    <select id="status" class="input" :value="task.status" :disabled="!canWrite" @change="change({ status: $event.target.value })"><option v-for="s in statuses" :key="s" :value="s">{{ STATUSES[s] }}</option></select>
                </div>
                <div class="field" style="margin-bottom: 0">
                    <label for="assignee">{{ t('Assigned to') }}</label>
                    <select id="assignee" class="input" :value="task.assignee?.id ?? ''" :disabled="!canWrite" @change="change({ assignee: $event.target.value ? Number($event.target.value) : null })">
                        <option value="">{{ t('Nobody') }}</option>
                        <option v-for="p in choices" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>
            </div>

            <div class="card">
                <div class="card-title">{{ t('Details') }}</div>
                <dl class="meta-list">
                    <dt>{{ t('Project') }}</dt><dd><Link :href="`/projects/${task.project.key}`">{{ task.project.name }}</Link></dd>
                    <dt>{{ t('Memory scope') }}</dt><dd><Link :href="`/entries?scope=${task.project.scope}`">{{ task.project.scopeName }}</Link></dd>
                    <dt>{{ t('Version') }}</dt><dd>{{ task.version }}</dd>
                    <dt>{{ t('Created') }}</dt><dd>{{ shortDate(task.createdAt) }}</dd>
                    <dt>{{ t('By') }}</dt><dd>{{ task.author.name }}<span v-if="task.author.agent" class="hint" style="display: inline"> {{ t('(agent)') }}</span></dd>
                    <template v-if="task.doneAt"><dt>{{ t('Finished') }}</dt><dd>{{ shortDate(task.doneAt) }}</dd></template>
                </dl>
            </div>

            <div v-if="cites.length" class="card">
                <div class="card-title"><Icon name="link" size="sm" /> {{ t('Cites') }}</div>
                <ul class="links-list"><li v-for="item in cites" :key="item.address"><Link :href="item.url"><Icon name="arrow" size="sm" /> {{ item.address }}</Link></li></ul>
            </div>

            <div v-if="canWrite && task.status !== 'done'" class="card">
                <div class="card-title"><Icon name="bot" size="sm" /> {{ t('With your agent') }}</div>
                <p class="hint" style="margin: 0">{{ t('Say: “take :task in Mizarel”. It gets the description, the notes and the entries it needs.', { task: task.address }) }}</p>
            </div>
        </aside>
    </div>
</template>
