<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Logo from '../components/Logo.vue';
import Ago from '../components/Ago.vue';
import Author from '../components/Author.vue';
import { EVENTS, eventPhrase, number } from '../lib/format.js';
import { childrenOf, topScopes } from '../lib/scopes.js';

const props = defineProps({ stats: Object, always: Array, recent: Array });
const page = usePage();
const user = computed(() => page.props.auth.user);
const scopes = computed(() => page.props.navScopes ?? []);
// A parent counts its sub-scopes too: the cards and the totals are the top scopes.
const tops = computed(() => topScopes(scopes.value));
const subNames = (key) => childrenOf(scopes.value, key).map((s) => s.name).join(', ');
const totals = computed(() => tops.value.reduce((t, s) => ({ entries: t.entries + s.entries, documents: t.documents + s.documents }), { entries: 0, documents: 0 }));

const hour = new Date().getHours();
const greeting = hour < 13 ? 'Buongiorno' : hour < 18 ? 'Buon pomeriggio' : 'Buonasera';
const firstName = computed(() => (user.value?.name ?? '').split(' ')[0]);

const q = ref('');
const search = () => q.value.trim() && router.get('/cerca', { q: q.value.trim() });
</script>

<template>
    <Head title="Panoramica" />

    <section class="hero">
        <Logo class="logo-big" />
        <h1>{{ greeting }}, {{ firstName }}</h1>
        <p>La memoria comune del team di sviluppo: quello che sappiamo su progetti, server e modo di lavorare, scritto da noi e dai nostri agenti.</p>
        <form class="big-search" role="search" @submit.prevent="search">
            <Icon name="search" />
            <input v-model="q" type="search" placeholder="Cerca una voce, un documento, un ticket, un indirizzo come comune/stile-codice…" autofocus>
        </form>
    </section>

    <div class="stats">
        <Link class="card stat" href="/voci">
            <Icon name="book" size="lg" class="ico" />
            <div class="n">{{ number(totals.entries) }}</div><div class="l">voci</div>
        </Link>
        <Link class="card stat" href="/documenti">
            <Icon name="file" size="lg" class="ico" />
            <div class="n">{{ number(totals.documents) }}</div><div class="l">documenti</div>
        </Link>
        <Link class="card stat" href="/attivita">
            <Icon name="activity" size="lg" class="ico" />
            <div class="n">{{ number(stats.changes) }}</div>
            <div class="l">modifiche negli ultimi 7 giorni<template v-if="stats.by_agents">, {{ stats.by_agents }} dagli agenti</template></div>
        </Link>
        <Link class="card stat" href="/collega">
            <Icon name="bot" size="lg" class="ico" />
            <div class="n">{{ number(stats.agents) }}</div>
            <div class="l">{{ stats.agents === 1 ? 'agente collegato' : 'agenti collegati' }} questa settimana</div>
        </Link>
    </div>

    <div class="with-rail" style="margin-top: 30px">
        <div>
            <h2 class="section" style="margin-top: 0"><Icon name="activity" size="sm" /> Ultime modifiche <Link class="more" href="/attivita">Tutta l'attività →</Link></h2>
            <div class="card">
                <ul v-if="recent.length" class="feed">
                    <li v-for="(event, i) in recent" :key="i">
                        <span :class="['ev', event.event]"><Icon :name="EVENTS[event.event]?.icon ?? 'edit'" size="sm" /></span>
                        <div class="line">
                            <Link class="title" :href="event.url">{{ event.title }}</Link>
                            <div class="sub">
                                <span class="addr">{{ event.address }}</span>
                                <span><Author :author="event.author" /> {{ eventPhrase(event.event, event.kind) }}</span>
                            </div>
                        </div>
                        <Ago :at="event.at" />
                    </li>
                </ul>
                <div v-else class="empty"><Icon name="sparkle" /><div>Ancora niente. Il primo agente collegato comincerà a scrivere qui.</div></div>
            </div>

            <h2 class="section"><Icon name="layers" size="sm" /> Ambiti</h2>
            <div class="scopes">
                <Link v-for="scope in tops" :key="scope.key" class="card scope-card" :href="`/voci?scope=${scope.key}`">
                    <div class="k">{{ scope.key }}</div>
                    <div class="n">{{ scope.name }}</div>
                    <div class="d">{{ scope.description }}</div>
                    <div v-if="subNames(scope.key)" class="d subs">Sottoambiti: {{ subNames(scope.key) }}</div>
                    <div class="c"><span>{{ scope.entries }} voci</span><span>{{ scope.documents }} documenti</span></div>
                </Link>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="card-title"><Icon name="star" size="sm" /> Da sapere sempre</div>
                <p class="hint" style="margin: -4px 0 10px">Ogni agente le legge per intero all'inizio di ogni conversazione.</p>
                <ul class="links-list">
                    <li v-for="entry in always" :key="entry.id">
                        <Link :href="`/voci/${entry.scope}/${entry.name}`" :title="entry.description"><Icon name="arrow" size="sm" /> {{ entry.address }}</Link>
                    </li>
                    <li v-if="!always.length" class="hint">Nessuna.</li>
                </ul>
            </div>
            <div class="card">
                <div class="card-title"><Icon name="plug" size="sm" /> Il tuo agente</div>
                <p class="hint" style="margin: 0 0 12px">Cursor e Claude Code leggono e scrivono Mizarel da soli, con la tua chiave.</p>
                <Link class="btn sm" href="/collega"><Icon name="key" size="sm" /> Collega il tuo agente</Link>
            </div>
            <div v-if="user?.canWrite" class="card">
                <div class="card-title"><Icon name="plus" size="sm" /> Scrivi</div>
                <div class="actions">
                    <Link class="btn sm" href="/voci/nuova"><Icon name="book" size="sm" /> Nuova voce</Link>
                    <Link class="btn sm" href="/documenti/nuovo"><Icon name="file" size="sm" /> Documento</Link>
                </div>
            </div>
        </aside>
    </div>
</template>
