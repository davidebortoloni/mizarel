<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Ago from '../components/Ago.vue';
import { TYPES } from '../lib/format.js';

const props = defineProps({ stale: Array, duplicates: Array, days: Object });
const user = computed(() => usePage().props.auth.user);

const confirmEntry = (entry) => router.post(`/voci/${entry.scope}/${entry.name}/confermata`, {}, { preserveScroll: true });
function archive(entry) {
    if (!confirm(`Archiviare ${entry.address}? Resta consultabile e si può ripristinare.`)) return;
    router.post(`/voci/${entry.scope}/${entry.name}/archivio`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Da rivedere" />

    <div class="head">
        <div>
            <h1>Da rivedere</h1>
            <p class="lead">
                Una memoria scritta da tanti invecchia: qui ci sono le voci che nessuno tocca da un po' e quelle che sembrano dire la stessa cosa.
                Le voci di progetto tornano qui dopo {{ days.project }} giorni, le altre dopo {{ days.default }}.
            </p>
        </div>
    </div>

    <h2 class="section" style="margin-top: 0"><Icon name="clock" size="sm" /> Non toccate da un po' <span style="font-weight: 500">({{ stale.length }})</span></h2>
    <div v-if="stale.length" class="card list">
        <div v-for="entry in stale" :key="entry.id" class="item" style="grid-template-columns: minmax(0, 1fr) auto">
            <Link :href="`/voci/${entry.scope}/${entry.name}`" class="t" style="color: var(--ink)">{{ entry.description }}</Link>
            <div class="s">
                <span class="addr">{{ entry.scope }}/<b>{{ entry.name }}</b></span>
                <span :class="['type', entry.type]">{{ TYPES[entry.type]?.label }}</span>
                <span>ultima volta <Ago :at="entry.lastSeen" /></span>
            </div>
            <div v-if="user?.canWrite" class="actions" style="grid-row: 1 / span 2; grid-column: 2">
                <button type="button" class="btn sm" title="Il contenuto è ancora vero: esce da questa lista" @click="confirmEntry(entry)"><Icon name="check" size="sm" /> Ancora valida</button>
                <Link class="btn sm ghost" :href="`/voci/${entry.scope}/${entry.name}/modifica`"><Icon name="edit" size="sm" /> Aggiorna</Link>
                <button type="button" class="btn sm ghost" @click="archive(entry)"><Icon name="archive" size="sm" /> Archivia</button>
            </div>
        </div>
    </div>
    <div v-else class="card empty"><Icon name="check" /><div>Niente: ogni voce è stata scritta o confermata di recente.</div></div>

    <h2 class="section"><Icon name="layers" size="sm" /> Possibili doppioni <span style="font-weight: 500">({{ duplicates.length }})</span></h2>
    <p class="hint" style="margin-top: -4px">Voci con nomi o descrizioni che hanno quasi tutte le parole in comune. Se sono davvero la stessa cosa: si porta il contenuto in una e si archivia l'altra.</p>
    <div v-if="duplicates.length" class="card list">
        <div v-for="(pair, i) in duplicates" :key="i" class="item" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: center">
            <Link :href="`/voci/${pair.a.scope}/${pair.a.name}`" style="color: inherit">
                <div class="t">{{ pair.a.description }}</div>
                <div class="addr">{{ pair.a.address }}</div>
            </Link>
            <Link :href="`/voci/${pair.b.scope}/${pair.b.name}`" style="color: inherit">
                <div class="t">{{ pair.b.description }}</div>
                <div class="addr">{{ pair.b.address }}</div>
            </Link>
            <span class="chip">{{ pair.score }}% in comune</span>
        </div>
    </div>
    <div v-else class="card empty"><Icon name="check" /><div>Nessun doppione in vista.</div></div>
</template>
