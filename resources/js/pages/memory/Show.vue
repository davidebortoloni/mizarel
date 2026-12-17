<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Ago from '../../components/Ago.vue';
import Author from '../../components/Author.vue';
import Prose from '../../components/Prose.vue';
import { TYPES, VERSION_EVENTS, copy, number, shortDate } from '../../lib/format.js';

const props = defineProps({ entry: Object, history: Array, cites: Array, citedBy: Array, similar: Array });
const confirmEntry = () => router.post(`${base.value}/confermata`, {}, { preserveScroll: true });
const user = computed(() => usePage().props.auth.user);
const base = computed(() => `/voci/${props.entry.scope}/${props.entry.name}`);
const copied = ref(false);

async function copyAddress() {
    await copy(props.entry.address);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1400);
}

function archive(restore = false) {
    if (!restore && !confirm('Archiviare questa voce? Resta consultabile e si può ripristinare.')) return;
    router.post(`${base.value}/archivio`, restore ? { restore: 1 } : {}, { preserveScroll: true });
}

const changed = (version) => version.diff && version.diff.some((line) => line.type === 'add' || line.type === 'del');
</script>

<template>
    <Head :title="entry.address" />

    <div class="crumbs">
        <Link href="/voci">Voci</Link><span class="sep">/</span>
        <Link :href="`/voci?scope=${entry.scope}`">{{ entry.scopeName }}</Link><span class="sep">/</span>
        <span>{{ entry.name }}</span>
    </div>

    <div class="head">
        <div style="min-width: 0; flex: 1">
            <h1 :class="{ long: entry.description.length > 70 }">{{ entry.description }}</h1>
            <div class="actions" style="margin-top: 12px">
                <button type="button" :class="['copy-addr', { done: copied }]" title="Copia l'indirizzo" @click="copyAddress">
                    <span class="addr">{{ entry.scope }}/<b>{{ entry.name }}</b></span> <Icon :name="copied ? 'check' : 'copy'" size="sm" />
                </button>
                <span :class="['type', entry.type]">{{ TYPES[entry.type]?.label }}</span>
                <span v-if="entry.always" class="chip always"><Icon name="star" size="sm" /> da sapere sempre</span>
                <span v-if="entry.archivedAt" class="chip archived">archiviata il {{ shortDate(entry.archivedAt) }}</span>
            </div>
        </div>
        <div v-if="user?.canWrite" class="actions">
            <Link v-if="!entry.archivedAt" class="btn primary" :href="`${base}/modifica`"><Icon name="edit" size="sm" /> Modifica</Link>
            <button v-if="entry.archivedAt" type="button" class="btn" @click="archive(true)"><Icon name="restore" size="sm" /> Ripristina</button>
            <button v-else type="button" class="btn ghost" @click="archive()"><Icon name="archive" size="sm" /> Archivia</button>
        </div>
    </div>

    <div v-if="entry.stale" class="notice">
        <Icon name="clock" />
        <div style="flex: 1">Nessuno tocca questa voce da un po': {{ entry.type === 'project' ? 'se parla di uno stato, potrebbe essere superata' : 'vale la pena ricontrollarla' }}.</div>
        <button v-if="user?.canWrite" type="button" class="btn sm" @click="confirmEntry"><Icon name="check" size="sm" /> Ancora valida</button>
    </div>

    <div class="with-rail">
        <div>
            <Prose :html="entry.html" />

            <h2 class="section"><Icon name="history" size="sm" /> Storia</h2>
            <div class="card pad">
                <ol class="timeline">
                    <li class="tl now">
                        <span class="dot"><Icon name="check" /></span>
                        <div class="what"><b>Versione {{ entry.version }}</b>, quella attuale</div>
                        <div class="when"><Author :author="entry.author" /> · <Ago :at="entry.updatedAt" /></div>
                    </li>
                    <li v-for="version in history" :key="version.version" class="tl">
                        <span class="dot"><Icon :name="VERSION_EVENTS[version.event]?.icon ?? 'edit'" /></span>
                        <div class="what">
                            <b>Versione {{ version.version }}</b>
                            <span class="hint" style="display: inline"> · poi {{ VERSION_EVENTS[version.event]?.label ?? version.event }} da {{ version.replacedBy.name }}, <Ago :at="version.replacedAt" /></span>
                        </div>
                        <div class="when">scritta da <Author :author="version.author" /> · <Ago :at="version.writtenAt" /></div>
                        <details v-if="version.html">
                            <summary><Icon name="eye" size="sm" /> Testo di questa versione</summary>
                            <Prose :html="version.html" style="margin-top: 8px" />
                        </details>
                        <details v-else-if="changed(version) || version.descriptionChanged">
                            <summary><Icon name="eye" size="sm" /> Cosa è cambiato dopo</summary>
                            <p v-if="version.descriptionChanged" class="hint">Descrizione prima: «{{ version.description }}»</p>
                            <div v-if="changed(version)" class="diff">
                                <div v-for="(line, i) in version.diff" :key="i" :class="line.type">{{ line.type === 'skip' ? `${line.text} righe uguali` : line.text || ' ' }}</div>
                            </div>
                        </details>
                    </li>
                </ol>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="card-title">Dettagli</div>
                <dl class="meta-list">
                    <dt>Ambito</dt><dd><Link :href="`/voci?scope=${entry.scope}`">{{ entry.scopeName }}</Link></dd>
                    <dt>Tipo</dt><dd><span :class="['type', entry.type]">{{ TYPES[entry.type]?.label }}</span></dd>
                    <dt>Versione</dt><dd>{{ entry.version }}</dd>
                    <dt>Modificata</dt><dd><Ago :at="entry.updatedAt" /></dd>
                    <dt>Da</dt><dd>{{ entry.author.name }}<span v-if="entry.author.agent" class="hint" style="display: inline"> (agente)</span></dd>
                    <dt>Creata</dt><dd>{{ shortDate(entry.createdAt) }}</dd>
                    <template v-if="entry.reviewedAt"><dt>Confermata</dt><dd><Ago :at="entry.reviewedAt" /> da {{ entry.reviewedBy?.name }}</dd></template>
                    <dt>Lunghezza</dt><dd>{{ number(entry.length) }} caratteri</dd>
                </dl>
            </div>

            <div v-if="cites.length" class="card">
                <div class="card-title"><Icon name="link" size="sm" /> Cita</div>
                <ul class="links-list">
                    <li v-for="item in cites" :key="item.address"><Link :href="item.url"><Icon name="arrow" size="sm" /> {{ item.address }}</Link></li>
                </ul>
            </div>

            <div class="card">
                <div class="card-title"><Icon name="backlink" size="sm" /> Citata da</div>
                <ul v-if="citedBy.length" class="links-list">
                    <li v-for="item in citedBy" :key="item.address">
                        <Link :href="item.url" :title="item.title"><Icon :name="item.kind === 'document' ? 'file' : 'backlink'" size="sm" /> {{ item.address }}</Link>
                    </li>
                </ul>
                <p v-else class="hint" style="margin: 0">Nessun'altra voce la cita.</p>
            </div>

            <div v-if="similar.length" class="card">
                <div class="card-title"><Icon name="layers" size="sm" /> Simili</div>
                <p class="hint" style="margin: -4px 0 10px">Potrebbero parlare della stessa cosa.</p>
                <ul class="links-list">
                    <li v-for="item in similar" :key="item.address"><Link :href="item.url" :title="item.title"><Icon name="arrow" size="sm" /> {{ item.address }}</Link></li>
                </ul>
            </div>
        </aside>
    </div>
</template>
