<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Ago from '../../components/Ago.vue';
import Author from '../../components/Author.vue';
import Prose from '../../components/Prose.vue';
import CsvTable from '../../components/CsvTable.vue';

// highlight.js only arrives on the pages that show code or text.
const CodeView = defineAsyncComponent(() => import('../../components/CodeView.vue'));
import { copy, fileSize, number, shortDate } from '../../lib/format.js';

const props = defineProps({ document: Object, versions: Array, citedBy: Array });
const user = computed(() => usePage().props.auth.user);
const base = computed(() => `/documenti/${props.document.scope}/${props.document.slug}`);
const copied = ref(false);

// Files with a view of their own get two tabs: that view, and the text the agents read.
const previews = {
    table: { label: 'Tabella', icon: 'table' },
    markdown: { label: 'Impaginato', icon: 'eye' },
    pdf: { label: 'PDF', icon: 'eye' },
};
const tab = ref('preview');
const tabbed = computed(() => props.document.view in previews);
const preview = computed(() => previews[props.document.view] ?? previews.markdown);
const hint = computed(() => {
    if (props.document.view === 'pdf' && !props.document.length) return 'gli agenti non possono leggerlo: non ha testo';
    return tab.value === 'text' ? 'è quello che leggono gli agenti' : 'gli agenti leggono il testo';
});
watch(() => props.document.address, () => (tab.value = 'preview'));

// In the page the browser viewer opens as wide as the frame and without the thumbnails column;
// full screen and the new tab have the room for them, so there they stay.
const fullUrl = computed(() => (props.document.inlineUrl ? `${props.document.inlineUrl}#view=FitH` : null));
const isFullscreen = ref(false);
// Another query string (not just another #fragment), so the viewer really reloads with the thumbnails.
const pdfUrl = computed(() => {
    if (!props.document.inlineUrl) return null;
    return isFullscreen.value ? `${props.document.inlineUrl}&schermo=intero#view=FitH` : `${props.document.inlineUrl}#view=FitH&navpanes=0`;
});
const pdfFrame = ref(null);

function fullscreen() {
    pdfFrame.value?.requestFullscreen?.().catch(() => {
        // the browser said no (or has no full screen): the new tab is still there
    });
}

function onFullscreenChange() {
    isFullscreen.value = !!pdfFrame.value && document.fullscreenElement === pdfFrame.value;
}

onMounted(() => document.addEventListener('fullscreenchange', onFullscreenChange));
onBeforeUnmount(() => document.removeEventListener('fullscreenchange', onFullscreenChange));
const events = { update: 'sostituita', archive: 'archiviato', restore: 'ripristinato' };

async function copyAddress() {
    await copy(props.document.address);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1400);
}

// What a document of a repository is worth: the same words the agents read before it.
const natureHints = {
    analysis: "Un'analisi o una proposta: dice cosa si voleva fare, non cosa fa il codice.",
    guide: 'Una guida: spiega come funziona o come si fa, ma può essere rimasta indietro rispetto al codice.',
    report: "Un resoconto di un fatto passato, alla data dell'ultima modifica: non descrive com'è oggi.",
};
const natureHint = computed(() => natureHints[props.document.repo?.nature] ?? 'Non è detto che descriva il codice di oggi.');

function setNature(event) {
    router.post(`${base.value}/natura`, { nature: event.target.value || null }, { preserveScroll: true });
}

function archive(restore = false) {
    if (!restore && !confirm('Archiviare questo documento? Resta consultabile e si può ripristinare.')) return;
    router.post(`${base.value}/archivio`, restore ? { restore: 1 } : {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="document.title" />

    <div class="crumbs">
        <Link href="/documenti">Documenti</Link><span class="sep">/</span>
        <Link :href="`/documenti?scope=${document.scope}`">{{ document.scopeName }}</Link><span class="sep">/</span>
        <span>{{ document.slug }}</span>
    </div>

    <div class="head">
        <div style="min-width: 0; flex: 1">
            <h1 :class="{ long: document.title.length > 70 }">{{ document.title }}</h1>
            <p class="lead">{{ document.description }}</p>
            <div class="actions" style="margin-top: 12px">
                <button type="button" :class="['copy-addr', { done: copied }]" title="Copia l'indirizzo" @click="copyAddress">
                    <span class="addr">{{ document.scope }}/<b>{{ document.slug }}</b></span> <Icon :name="copied ? 'check' : 'copy'" size="sm" />
                </button>
                <span class="chip">{{ document.extension }}</span>
                <span v-if="document.repo" :class="['chip', 'nature', document.repo.nature ?? 'other']" :title="natureHint">{{ document.repo.natureLabel }}</span>
                <span v-if="document.archivedAt" class="chip archived">archiviato il {{ shortDate(document.archivedAt) }}</span>
            </div>
        </div>
        <div class="actions">
            <a v-if="document.downloadUrl" class="btn primary" :href="document.downloadUrl"><Icon name="download" size="sm" /> Scarica</a>
            <a v-if="document.repo" class="btn" :href="document.repo.url" target="_blank" rel="noopener"><Icon name="external" size="sm" /> Modifica nel repository</a>
            <template v-else-if="user?.canWrite">
                <Link v-if="!document.archivedAt" :class="['btn', { primary: document.kind === 'text' }]" :href="`${base}/modifica`">
                    <Icon :name="document.kind === 'file' ? 'upload' : 'edit'" size="sm" /> {{ document.kind === 'file' ? 'Nuova versione' : 'Modifica' }}
                </Link>
                <button v-if="document.archivedAt" type="button" class="btn" @click="archive(true)"><Icon name="restore" size="sm" /> Ripristina</button>
                <button v-else type="button" class="btn ghost" @click="archive()"><Icon name="archive" size="sm" /> Archivia</button>
            </template>
        </div>
    </div>

    <div v-if="document.repo" class="notice repo-notice">
        <Icon name="git" />
        <div>
            Dal repository <b>{{ document.repo.name }}</b> (branch {{ document.repo.branch }}), <code>{{ document.repo.path }}</code><template v-if="document.repo.updatedAt">, modificato nel repository il {{ shortDate(document.repo.updatedAt) }}</template>.
            {{ natureHint }} Mizarel lo aggiorna da solo ogni notte: si modifica nel repository.
        </div>
    </div>

    <div class="with-rail">
        <div>
            <template v-if="document.kind === 'file'">
                <template v-if="document.view === 'image'">
                    <h2 class="section" style="margin-top: 0"><Icon name="eye" size="sm" /> Immagine <span class="section-note">· gli agenti vedono solo titolo e descrizione</span></h2>
                    <div class="card image-view"><img :src="document.inlineUrl" :alt="document.title" /></div>
                </template>
                <div v-else-if="!document.view" class="notice"><Icon name="alert" /><div>Da questo file non è stato possibile estrarre il testo: gli agenti vedono solo titolo e descrizione, e possono dare il link per scaricarlo.</div></div>
                <template v-else-if="tabbed">
                    <h2 class="section" style="margin-top: 0"><Icon name="eye" size="sm" /> Contenuto</h2>
                    <div class="card editor-box">
                        <div class="editor-tabs">
                            <button type="button" :class="{ on: tab === 'preview' }" @click="tab = 'preview'"><Icon :name="preview.icon" size="sm" /> {{ preview.label }}</button>
                            <button type="button" :class="{ on: tab === 'text' }" @click="tab = 'text'"><Icon name="file" size="sm" /> Testo</button>
                            <span class="hint">{{ hint }}</span>
                            <template v-if="document.view === 'pdf' && tab === 'preview'">
                                <button type="button" class="tab-action" title="Leggi il PDF a schermo intero" @click="fullscreen"><Icon name="expand" size="sm" /> Schermo intero</button>
                                <a class="tab-action" :href="fullUrl" target="_blank" rel="noopener" title="Apri il PDF in una nuova scheda"><Icon name="external" size="sm" /> Apri in una scheda</a>
                            </template>
                        </div>
                        <template v-if="tab === 'preview'">
                            <CsvTable v-if="document.view === 'table'" :url="`${base}/righe`" />
                            <Prose v-else-if="document.view === 'markdown'" :html="document.html" bare />
                            <iframe v-else-if="document.view === 'pdf'" ref="pdfFrame" class="pdf-view" :src="pdfUrl" :title="document.title"></iframe>
                        </template>
                        <div v-else-if="!document.length" class="csv-empty">Da questo PDF non è stato possibile estrarre il testo, forse perché è una scansione: gli agenti vedono solo titolo e descrizione.</div>
                        <CodeView v-else :text="document.body" :truncated="document.bodyTruncated" />
                    </div>
                </template>
                <template v-else>
                    <h2 class="section" style="margin-top: 0"><Icon name="eye" size="sm" /> Testo estratto <span class="section-note">· è quello che leggono gli agenti</span></h2>
                    <div class="card code-card"><CodeView :text="document.body" :language="document.language" :truncated="document.bodyTruncated" /></div>
                </template>
            </template>
            <Prose v-else :html="document.html" />

            <h2 class="section"><Icon name="history" size="sm" /> Versioni</h2>
            <div class="card pad">
                <ol class="timeline">
                    <li class="tl now">
                        <span class="dot"><Icon name="check" /></span>
                        <div class="what"><b>Versione {{ document.version }}</b>, quella attuale <span v-if="document.note" class="hint" style="display: inline">· {{ document.note }}</span></div>
                        <div class="when"><Author :author="document.author" /> · <Ago :at="document.updatedAt" /></div>
                    </li>
                    <li v-for="version in versions" :key="version.version" class="tl">
                        <span class="dot"><Icon name="history" /></span>
                        <div class="what"><b>Versione {{ version.version }}</b> <span v-if="version.note" class="hint" style="display: inline">· {{ version.note }}</span></div>
                        <div class="when"><Author :author="version.author" /> · <Ago :at="version.writtenAt" /> · poi {{ events[version.event] ?? version.event }} da {{ version.replacedBy.name }}</div>
                        <a v-if="version.downloadUrl" class="btn sm" style="margin-top: 8px" :href="version.downloadUrl"><Icon name="download" size="sm" /> {{ version.fileName }}</a>
                        <details v-else-if="version.html">
                            <summary><Icon name="eye" size="sm" /> Testo di questa versione</summary>
                            <Prose :html="version.html" style="margin-top: 8px" />
                        </details>
                    </li>
                </ol>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="card-title">Dettagli</div>
                <dl class="meta-list">
                    <dt>Ambito</dt><dd><Link :href="`/documenti?scope=${document.scope}`">{{ document.scopeName }}</Link></dd>
                    <template v-if="document.kind === 'file'">
                        <dt>File</dt><dd>{{ document.fileName }}</dd>
                        <dt>Dimensione</dt><dd>{{ fileSize(document.size) }}</dd>
                    </template>
                    <dt>Testo</dt><dd>{{ number(document.length) }} caratteri</dd>
                    <dt>Versione</dt><dd>{{ document.version }}</dd>
                    <dt>Modificato</dt><dd><Ago :at="document.updatedAt" /></dd>
                    <dt>Da</dt><dd>{{ document.author.name }}</dd>
                </dl>
            </div>
            <div v-if="document.repo" class="card">
                <div class="card-title"><Icon name="git" size="sm" /> Repository</div>
                <dl class="meta-list">
                    <dt>Repository</dt><dd>{{ document.repo.name }}</dd>
                    <dt>Branch</dt><dd>{{ document.repo.branch }}</dd>
                    <dt>Modificato</dt><dd>{{ document.repo.updatedAt ? shortDate(document.repo.updatedAt) : '—' }}</dd>
                    <dt>Tipo</dt>
                    <dd v-if="user?.isAdmin">
                        <select class="input nature-select" :value="document.repo.nature ?? ''" title="Se la regola ha sbagliato: resta anche dopo gli aggiornamenti notturni" @change="setNature">
                            <option value="analysis">Analisi o proposta</option>
                            <option value="guide">Guida</option>
                            <option value="report">Resoconto</option>
                            <option value="">Documento</option>
                        </select>
                    </dd>
                    <dd v-else>{{ document.repo.natureLabel }}</dd>
                </dl>
                <p class="hint" style="margin: 10px 0 0">{{ document.repo.natureLocked ? 'Tipo scelto da un admin.' : 'Tipo ricavato da cartella e nome del file.' }}</p>
            </div>
            <div class="card">
                <div class="card-title"><Icon name="backlink" size="sm" /> Citato da</div>
                <ul v-if="citedBy.length" class="links-list">
                    <li v-for="item in citedBy" :key="item.address"><Link :href="item.url" :title="item.title"><Icon name="backlink" size="sm" /> {{ item.address }}</Link></li>
                </ul>
                <p v-else class="hint" style="margin: 0">Nessuna voce lo cita.</p>
            </div>
        </aside>
    </div>
</template>
