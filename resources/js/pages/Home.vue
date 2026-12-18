<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Logo from '../components/Logo.vue';
import Ago from '../components/Ago.vue';
import Author from '../components/Author.vue';
import TaskRow from '../components/TaskRow.vue';
import { describe, number, plural } from '../lib/format.js';
import { t } from '../lib/i18n.js';
import { childrenOf, topScopes } from '../lib/scopes.js';

const props = defineProps({ stats: Object, tasks: Object, always: Array, recent: Array });
const page = usePage();
const user = computed(() => page.props.auth.user);
const scopes = computed(() => page.props.navScopes ?? []);
// A parent counts its sub-scopes too: the cards and the totals are the top scopes.
const tops = computed(() => topScopes(scopes.value));
const subNames = (key) => childrenOf(scopes.value, key).map((s) => s.name).join(', ');
const totals = computed(() => tops.value.reduce((t, s) => ({ entries: t.entries + s.entries, documents: t.documents + s.documents }), { entries: 0, documents: 0 }));

const hour = new Date().getHours();
const firstName = computed(() => (user.value?.name ?? '').split(' ')[0]);
const greeting = computed(() => {
    const name = firstName.value;
    if (hour < 13) return t('Good morning, :name', { name });
    if (hour < 18) return t('Good afternoon, :name', { name });
    return t('Good evening, :name', { name });
});

const q = ref('');
const search = () => q.value.trim() && router.get('/search', { q: q.value.trim() });
</script>

<template>
    <Head :title="t('Overview')" />

    <section class="hero">
        <Logo class="logo-big" />
        <h1>{{ greeting }}</h1>
        <p>{{ t('The shared memory of the development team: what we know about projects, servers and the way we work, written by us and by our agents.') }}</p>
        <form class="big-search" role="search" @submit.prevent="search">
            <Icon name="search" />
            <input v-model="q" type="search" :placeholder="t('Search for an entry, a document, a ticket, an address like general/code-style…')" autofocus>
        </form>
    </section>

    <div class="stats">
        <Link class="card stat" href="/entries">
            <Icon name="book" size="lg" class="ico" />
            <div class="n">{{ number(totals.entries) }}</div><div class="l">{{ t('entries') }}</div>
        </Link>
        <Link class="card stat" href="/documents">
            <Icon name="file" size="lg" class="ico" />
            <div class="n">{{ number(totals.documents) }}</div><div class="l">{{ t('documents') }}</div>
        </Link>
        <Link class="card stat" href="/activity">
            <Icon name="activity" size="lg" class="ico" />
            <div class="n">{{ number(stats.changes) }}</div>
            <div class="l">{{ stats.by_agents ? t('changes in the last 7 days, :count by agents', { count: number(stats.by_agents) }) : t('changes in the last 7 days') }}</div>
        </Link>
        <Link class="card stat" href="/connect">
            <Icon name="bot" size="lg" class="ico" />
            <div class="n">{{ number(stats.agents) }}</div>
            <div class="l">{{ stats.agents === 1 ? t('agent connected this week') : t('agents connected this week') }}</div>
        </Link>
    </div>

    <div class="with-rail" style="margin-top: 30px">
        <div>
            <template v-if="tasks.total">
                <h2 class="section" style="margin-top: 0"><Icon name="board" size="sm" /> {{ t('My tasks') }} <Link class="more" href="/projects">{{ tasks.total > tasks.items.length ? t('and :n more →', { n: tasks.total - tasks.items.length }) : t('All projects →') }}</Link></h2>
                <div class="card list"><TaskRow v-for="task in tasks.items" :key="task.address" :task="task" mine /></div>
            </template>

            <h2 class="section" :style="{ marginTop: tasks.total ? undefined : 0 }"><Icon name="activity" size="sm" /> {{ t('Latest changes') }} <Link class="more" href="/activity">{{ t('All activity →') }}</Link></h2>
            <div class="card">
                <ul v-if="recent.length" class="feed">
                    <li v-for="(event, i) in recent" :key="i">
                        <span :class="['ev', event.event]"><Icon :name="describe(event).icon" size="sm" /></span>
                        <div class="line">
                            <Link class="title" :href="event.url">{{ event.title }}</Link>
                            <div class="sub">
                                <span class="addr">{{ event.address }}</span>
                                <span><Author :author="event.author" /> {{ describe(event).text }}</span>
                            </div>
                        </div>
                        <Ago :at="event.at" />
                    </li>
                </ul>
                <div v-else class="empty"><Icon name="sparkle" /><div>{{ t('Nothing yet. The first agent you connect will start writing here.') }}</div></div>
            </div>

            <h2 class="section"><Icon name="layers" size="sm" /> {{ t('Scopes') }}</h2>
            <div class="scopes">
                <Link v-for="scope in tops" :key="scope.key" class="card scope-card" :href="`/entries?scope=${scope.key}`">
                    <div class="k">{{ scope.key }}</div>
                    <div class="n">{{ scope.name }}</div>
                    <div class="d">{{ scope.description }}</div>
                    <div v-if="subNames(scope.key)" class="d subs">{{ t('Sub-scopes: :names', { names: subNames(scope.key) }) }}</div>
                    <div class="c"><span>{{ plural(scope.entries, t('entry'), t('entries')) }}</span><span>{{ plural(scope.documents, t('document'), t('documents')) }}</span></div>
                </Link>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="card-title"><Icon name="star" size="sm" /> {{ t('Always good to know') }}</div>
                <p class="hint" style="margin: -4px 0 10px">{{ t('Every agent reads these in full at the start of every conversation.') }}</p>
                <ul class="links-list">
                    <li v-for="entry in always" :key="entry.id">
                        <Link :href="`/entries/${entry.scope}/${entry.name}`" :title="entry.description"><Icon name="arrow" size="sm" /> {{ entry.address }}</Link>
                    </li>
                    <li v-if="!always.length" class="hint">{{ t('None.') }}</li>
                </ul>
            </div>
            <div class="card">
                <div class="card-title"><Icon name="plug" size="sm" /> {{ t('Your agent') }}</div>
                <p class="hint" style="margin: 0 0 12px">{{ t('Cursor and Claude Code read and write Mizarel on their own, with your key.') }}</p>
                <Link class="btn sm" href="/connect"><Icon name="key" size="sm" /> {{ t('Connect your agent') }}</Link>
            </div>
            <div v-if="user?.canWrite" class="card">
                <div class="card-title"><Icon name="plus" size="sm" /> {{ t('Write') }}</div>
                <div class="actions">
                    <Link class="btn sm" href="/entries/new"><Icon name="book" size="sm" /> {{ t('New entry') }}</Link>
                    <Link class="btn sm" href="/documents/new"><Icon name="file" size="sm" /> {{ t('Document') }}</Link>
                </div>
            </div>
        </aside>
    </div>
</template>
