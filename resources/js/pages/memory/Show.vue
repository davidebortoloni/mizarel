<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Ago from '../../components/Ago.vue';
import Author from '../../components/Author.vue';
import Prose from '../../components/Prose.vue';
import { TYPES, VERSION_EVENTS, copy, number, shortDate } from '../../lib/format.js';
import { t } from '../../lib/i18n.js';

const props = defineProps({ entry: Object, history: Array, cites: Array, citedBy: Array, similar: Array });
const confirmEntry = () => router.post(`${base.value}/confirm`, {}, { preserveScroll: true });
const user = computed(() => usePage().props.auth.user);
const base = computed(() => `/entries/${props.entry.scope}/${props.entry.name}`);
const copied = ref(false);

async function copyAddress() {
    await copy(props.entry.address);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1400);
}

function archive(restore = false) {
    if (!restore && !confirm(t('Archive this entry? It stays readable and can be restored.'))) return;
    router.post(`${base.value}/archive`, restore ? { restore: 1 } : {}, { preserveScroll: true });
}

const changed = (version) => version.diff && version.diff.some((line) => line.type === 'add' || line.type === 'del');
</script>

<template>
    <Head :title="entry.address" />

    <div class="crumbs">
        <Link href="/entries">{{ t('Entries') }}</Link><span class="sep">/</span>
        <Link :href="`/entries?scope=${entry.scope}`">{{ entry.scopeName }}</Link><span class="sep">/</span>
        <span>{{ entry.name }}</span>
    </div>

    <div class="head">
        <div style="min-width: 0; flex: 1">
            <h1 :class="{ long: entry.description.length > 70 }">{{ entry.description }}</h1>
            <div class="actions" style="margin-top: 12px">
                <button type="button" :class="['copy-addr', { done: copied }]" :title="t('Copy the address')" @click="copyAddress">
                    <span class="addr">{{ entry.scope }}/<b>{{ entry.name }}</b></span> <Icon :name="copied ? 'check' : 'copy'" size="sm" />
                </button>
                <span :class="['type', entry.type]">{{ TYPES[entry.type]?.label }}</span>
                <span v-if="entry.always" class="chip always"><Icon name="star" size="sm" /> {{ t('always loaded') }}</span>
                <span v-if="entry.archivedAt" class="chip archived">{{ t('archived on :date', { date: shortDate(entry.archivedAt) }) }}</span>
            </div>
        </div>
        <div v-if="user?.canWrite" class="actions">
            <Link v-if="!entry.archivedAt" class="btn primary" :href="`${base}/edit`"><Icon name="edit" size="sm" /> {{ t('Edit') }}</Link>
            <button v-if="entry.archivedAt" type="button" class="btn" @click="archive(true)"><Icon name="restore" size="sm" /> {{ t('Restore') }}</button>
            <button v-else type="button" class="btn ghost" @click="archive()"><Icon name="archive" size="sm" /> {{ t('Archive') }}</button>
        </div>
    </div>

    <div v-if="entry.stale" class="notice">
        <Icon name="clock" />
        <div style="flex: 1">{{ entry.type === 'project' ? t('Nobody has touched this entry in a while: if it describes how things stand, it may be out of date.') : t('Nobody has touched this entry in a while: it is worth checking it again.') }}</div>
        <button v-if="user?.canWrite" type="button" class="btn sm" @click="confirmEntry"><Icon name="check" size="sm" /> {{ t('Still valid') }}</button>
    </div>

    <div class="with-rail">
        <div>
            <Prose :html="entry.html" />

            <h2 class="section"><Icon name="history" size="sm" /> {{ t('History') }}</h2>
            <div class="card pad">
                <ol class="timeline">
                    <li class="tl now">
                        <span class="dot"><Icon name="check" /></span>
                        <div class="what"><b>{{ t('Version :n', { n: entry.version }) }}</b>, {{ t('the current one') }}</div>
                        <div class="when"><Author :author="entry.author" /> · <Ago :at="entry.updatedAt" /></div>
                    </li>
                    <li v-for="version in history" :key="version.version" class="tl">
                        <span class="dot"><Icon :name="VERSION_EVENTS[version.event]?.icon ?? 'edit'" /></span>
                        <div class="what">
                            <b>{{ t('Version :n', { n: version.version }) }}</b>
                            <span class="hint" style="display: inline"> · {{ t('then :event by :name', { event: VERSION_EVENTS[version.event]?.label ?? version.event, name: version.replacedBy.name }) }}, <Ago :at="version.replacedAt" /></span>
                        </div>
                        <div class="when">{{ t('written by') }} <Author :author="version.author" /> · <Ago :at="version.writtenAt" /></div>
                        <details v-if="version.html">
                            <summary><Icon name="eye" size="sm" /> {{ t('Text of this version') }}</summary>
                            <Prose :html="version.html" style="margin-top: 8px" />
                        </details>
                        <details v-else-if="changed(version) || version.descriptionChanged">
                            <summary><Icon name="eye" size="sm" /> {{ t('What changed next') }}</summary>
                            <p v-if="version.descriptionChanged" class="hint">{{ t('Description before: “:text”', { text: version.description }) }}</p>
                            <div v-if="changed(version)" class="diff">
                                <div v-for="(line, i) in version.diff" :key="i" :class="line.type">{{ line.type === 'skip' ? t(':n unchanged lines', { n: line.text }) : line.text || ' ' }}</div>
                            </div>
                        </details>
                    </li>
                </ol>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="card-title">{{ t('Details') }}</div>
                <dl class="meta-list">
                    <dt>{{ t('Scope') }}</dt><dd><Link :href="`/entries?scope=${entry.scope}`">{{ entry.scopeName }}</Link></dd>
                    <dt>{{ t('Type') }}</dt><dd><span :class="['type', entry.type]">{{ TYPES[entry.type]?.label }}</span></dd>
                    <dt>{{ t('Version') }}</dt><dd>{{ entry.version }}</dd>
                    <dt>{{ t('Changed') }}</dt><dd><Ago :at="entry.updatedAt" /></dd>
                    <dt>{{ t('By') }}</dt><dd>{{ entry.author.name }}<span v-if="entry.author.agent" class="hint" style="display: inline"> {{ t('(agent)') }}</span></dd>
                    <dt>{{ t('Created') }}</dt><dd>{{ shortDate(entry.createdAt) }}</dd>
                    <template v-if="entry.reviewedAt"><dt>{{ t('Confirmed') }}</dt><dd><Ago :at="entry.reviewedAt" /> {{ t('by :name', { name: entry.reviewedBy?.name }) }}</dd></template>
                    <dt>{{ t('Length') }}</dt><dd>{{ t(':n characters', { n: number(entry.length) }) }}</dd>
                </dl>
            </div>

            <div v-if="cites.length" class="card">
                <div class="card-title"><Icon name="link" size="sm" /> {{ t('Cites') }}</div>
                <ul class="links-list">
                    <li v-for="item in cites" :key="item.address"><Link :href="item.url"><Icon name="arrow" size="sm" /> {{ item.address }}</Link></li>
                </ul>
            </div>

            <div class="card">
                <div class="card-title"><Icon name="backlink" size="sm" /> {{ t('Cited by') }}</div>
                <ul v-if="citedBy.length" class="links-list">
                    <li v-for="item in citedBy" :key="item.address">
                        <Link :href="item.url" :title="item.title"><Icon :name="{ document: 'file', task: 'board' }[item.kind] ?? 'backlink'" size="sm" /> {{ item.address }}</Link>
                    </li>
                </ul>
                <p v-else class="hint" style="margin: 0">{{ t('No other entry cites it.') }}</p>
            </div>

            <div v-if="similar.length" class="card">
                <div class="card-title"><Icon name="layers" size="sm" /> {{ t('Similar') }}</div>
                <p class="hint" style="margin: -4px 0 10px">{{ t('They may be about the same thing.') }}</p>
                <ul class="links-list">
                    <li v-for="item in similar" :key="item.address"><Link :href="item.url" :title="item.title"><Icon name="arrow" size="sm" /> {{ item.address }}</Link></li>
                </ul>
            </div>
        </aside>
    </div>
</template>
