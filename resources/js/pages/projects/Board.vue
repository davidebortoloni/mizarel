<script setup>
// The board of a project. Cards are dragged with the mouse; with a finger or the
// keyboard the menu of each card does the same. It asks for the columns again
// every few seconds, because agents move the tasks too.
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import { STATUSES, initials } from '../../lib/format.js';
import { t } from '../../lib/i18n.js';

const props = defineProps({ project: Object, statuses: Array, columns: Object, people: Array, scopes: Array });
const me = computed(() => usePage().props.auth.user);
const canWrite = computed(() => !!me.value?.canWrite && !props.project.archivedAt);

usePoll(8000, { only: ['columns'] });

// What is on the screen: the columns of the server, moved ahead of it while a change is on its way.
const board = ref({});
const dragging = ref(null);
const waiting = ref(0);
const copyColumns = () => Object.fromEntries(props.statuses.map((s) => [s, { ...props.columns[s], tasks: [...props.columns[s].tasks] }]));
const refresh = () => !dragging.value && !waiting.value && (board.value = copyColumns());
watch(() => props.columns, refresh, { immediate: true });

const who = ref('');
const shown = (status) => board.value[status].tasks.filter((task) => who.value === '' || (who.value === 'none' ? !task.assignee : String(task.assignee?.id) === who.value));

/** Moves a card: on the screen at once, then on the server, which has the last word. */
function move(task, status, before) {
    const from = board.value[task.status];
    const to = board.value[status];
    from.tasks = from.tasks.filter((other) => other.address !== task.address);
    if (status !== task.status) {
        from.total--;
        to.total++;
    }
    const index = before ? to.tasks.findIndex((other) => other.address === before) : status === 'done' ? 0 : to.tasks.length;
    to.tasks.splice(index < 0 ? to.tasks.length : index, 0, { ...task, status });

    // In «Done» the last one finished goes on top: the place is the server's choice.
    waiting.value++;
    router.put(`/tasks/${task.address}`, status === 'done' ? { status } : { status, before: before ?? null }, {
        preserveScroll: true,
        only: ['columns', 'errors'],
        onFinish: () => {
            waiting.value--;
            refresh();
        },
    });
}

// ---------- dragging ----------

const target = ref({ status: null, before: null });

function start(event, task) {
    dragging.value = task;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', task.address);
}

function over(event, status) {
    if (!dragging.value) return;
    event.preventDefault();
    // In front of the first card whose middle is below the pointer.
    const cards = [...event.currentTarget.querySelectorAll('.task-card')].filter((el) => el.dataset.address !== dragging.value.address);
    const next = status === 'done' ? cards[0] : cards.find((el) => {
        const box = el.getBoundingClientRect();
        return event.clientY < box.top + box.height / 2;
    });
    target.value = { status, before: next?.dataset.address ?? null };
}

function drop(event, status) {
    event.preventDefault();
    const task = dragging.value;
    const { before } = target.value;
    stop();
    if (!task) return;
    const list = shown(status).map((other) => other.address);
    const after = list[list.indexOf(task.address) + 1] ?? null;
    if (status === task.status && (status === 'done' || before === after)) return;
    move(task, status, before);
}

function stop() {
    dragging.value = null;
    target.value = { status: null, before: null };
    refresh();
}

// ---------- new tasks, the project itself ----------

const addingTo = ref(null);
const title = ref('');
const titleInput = ref(null);

async function openAdd(status) {
    addingTo.value = addingTo.value === status ? null : status;
    title.value = '';
    await nextTick();
    titleInput.value?.[0]?.focus();
}

function add() {
    if (!title.value.trim()) return;
    const assignee = who.value && who.value !== 'none' ? { assignee: Number(who.value) } : {};
    router.post(`/projects/${props.project.key}/tasks`, { title: title.value, status: addingTo.value, ...assignee }, {
        preserveScroll: true,
        only: ['columns', 'errors'],
        onSuccess: () => (title.value = ''),
    });
}

const editing = ref(false);
const form = useForm({ name: '', description: '', scope: '' });

function edit() {
    Object.assign(form, { name: props.project.name, description: props.project.description, scope: props.project.scope });
    editing.value = !editing.value;
}

const save = () => form.put(`/projects/${props.project.key}`, { preserveScroll: true, onSuccess: () => (editing.value = false) });

function archive(restore = false) {
    if (!restore && !confirm(t('Archive this project? Its tasks stay readable, and it can be restored.'))) return;
    router.post(`/projects/${props.project.key}/archive`, restore ? { restore: 1 } : {});
}
</script>

<template>
    <Head :title="project.name" />

    <div class="crumbs"><Link href="/projects">{{ t('Projects') }}</Link><span class="sep">/</span><span>{{ project.key }}</span></div>
    <div class="head board-head">
        <div style="min-width: 0; flex: 1">
            <h1>{{ project.name }}</h1>
            <p class="lead">{{ project.description }}</p>
        </div>
        <div class="actions">
            <select v-model="who" class="input who" :aria-label="t('Show the tasks of')">
                <option value="">{{ t('Everyone') }}</option>
                <option v-if="people.some((p) => p.id === me?.id)" :value="String(me.id)">{{ t('My tasks') }}</option>
                <option value="none">{{ t('Nobody') }}</option>
                <option v-for="p in people.filter((p) => p.id !== me?.id)" :key="p.id" :value="String(p.id)">{{ p.name }}</option>
            </select>
            <Link class="btn" :href="`/entries?scope=${project.scope}`" :title="t('The memory this project uses')"><Icon name="book" size="sm" /> {{ project.scopeName }}</Link>
            <button v-if="canWrite" type="button" class="btn ghost" @click="edit"><Icon name="edit" size="sm" /> {{ t('Edit') }}</button>
        </div>
    </div>

    <div v-if="project.archivedAt" class="notice">
        <Icon name="archive" /><div style="flex: 1">{{ t('This project is archived: its tasks can be read, not changed.') }}</div>
        <button v-if="me?.canWrite" type="button" class="btn sm" @click="archive(true)"><Icon name="restore" size="sm" /> {{ t('Restore') }}</button>
    </div>

    <form v-if="editing && canWrite" class="card pad" style="margin-bottom: 22px" @submit.prevent="save">
        <div class="grid-2">
            <div class="field"><label for="name">{{ t('Name') }}</label><input id="name" v-model="form.name" class="input" type="text" required maxlength="120"></div>
            <div class="field">
                <label for="scope">{{ t('Memory scope') }}</label>
                <select id="scope" v-model="form.scope" class="input"><option v-for="s in scopes" :key="s.key" :value="s.key">{{ s.nested ? '↳ ' : '' }}{{ s.name }}</option></select>
            </div>
        </div>
        <div class="field"><label for="description">{{ t('Description') }}</label><input id="description" v-model="form.description" class="input" type="text" required maxlength="300"></div>
        <div class="actions">
            <button type="submit" class="btn primary" :disabled="form.processing">{{ t('Save') }}</button>
            <button type="button" class="btn ghost" @click="editing = false">{{ t('Cancel') }}</button>
            <button type="button" class="btn ghost" style="margin-left: auto" @click="archive()"><Icon name="archive" size="sm" /> {{ t('Archive') }}</button>
        </div>
    </form>

    <div class="board">
        <section
            v-for="status in statuses" :key="status" :class="['column', status, { over: target.status === status }]" :aria-label="STATUSES[status]"
            @dragover="over($event, status)" @drop="drop($event, status)"
        >
            <header>
                <span :class="['status', status]">{{ STATUSES[status] }}</span> <span class="count">{{ who === '' ? board[status].total : shown(status).length }}</span>
                <button v-if="canWrite" type="button" class="icon-btn" :aria-label="t('New task in “:status”', { status: STATUSES[status] })" :title="t('New task')" @click="openAdd(status)"><Icon :name="addingTo === status ? 'x' : 'plus'" size="sm" /></button>
            </header>

            <form v-if="addingTo === status" class="quick-add" @submit.prevent="add">
                <input ref="titleInput" v-model="title" class="input" type="text" maxlength="200" :placeholder="t('What has to be done?')" :aria-label="t('Title')" @keydown.esc="addingTo = null">
                <div class="hint">{{ t('Enter adds it, Esc closes.') }}</div>
            </form>

            <div class="cards">
                <template v-for="task in shown(status)" :key="task.address">
                    <div v-if="dragging && target.status === status && target.before === task.address" class="drop-line"></div>
                    <article
                        :class="['task-card', { dragged: dragging?.address === task.address }]" :data-address="task.address" :draggable="canWrite"
                        @dragstart="start($event, task)" @dragend="stop"
                    >
                        <Link :href="`/tasks/${task.address}`" class="title" draggable="false">{{ task.title }}</Link>
                        <div class="foot">
                            <span class="addr">{{ task.address }}</span>
                            <span v-if="task.notes" class="notes" :title="t('Notes')"><Icon name="note" size="sm" /> {{ task.notes }}</span>
                            <select v-if="canWrite" class="move" :value="task.status" :aria-label="t('Move :task to', { task: task.address })" @change="move(task, $event.target.value, null)">
                                <option v-for="s in statuses" :key="s" :value="s">{{ STATUSES[s] }}</option>
                            </select>
                            <span v-if="task.assignee" class="avatar sm" :title="task.assignee.name">{{ initials(task.assignee.name) }}</span>
                        </div>
                    </article>
                </template>
                <div v-if="dragging && target.status === status && !target.before" class="drop-line"></div>
                <Link v-if="who === '' && board[status].total > board[status].tasks.length" class="more" :href="`/projects/${project.key}?done=all`" preserve-scroll>{{ t('Show all :n', { n: board[status].total }) }}</Link>
            </div>
        </section>
    </div>
</template>
