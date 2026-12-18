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
import { t } from '../../lib/i18n.js';

const props = defineProps({ document: Object, versions: Array, citedBy: Array });
const user = computed(() => usePage().props.auth.user);
const base = computed(() => `/documents/${props.document.scope}/${props.document.slug}`);
const copied = ref(false);

// Files with a view of their own get two tabs: that view, and the text the agents read.
const previews = {
    table: { get label() { return t('Table'); }, icon: 'table' },
    markdown: { get label() { return t('Formatted'); }, icon: 'eye' },
    pdf: { label: 'PDF', icon: 'eye' },
};
const tab = ref('preview');
const tabbed = computed(() => props.document.view in previews);
const preview = computed(() => previews[props.document.view] ?? previews.markdown);
const hint = computed(() => {
    if (props.document.view === 'pdf' && !props.document.length) return t('the agents cannot read it: it has no text');
    return tab.value === 'text' ? t('this is what the agents read') : t('the agents read the text');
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
// What happened to a version afterwards, said in full so each language can build its own sentence.
function replacedBy(version) {
    const name = version.replacedBy.name;
    if (version.event === 'update') return t('then replaced by :name', { name });
    if (version.event === 'archive') return t('then archived by :name', { name });
    if (version.event === 'restore') return t('then restored by :name', { name });
    return t('then :event by :name', { event: version.event, name });
}

async function copyAddress() {
    await copy(props.document.address);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1400);
}

// What a document of a repository is worth: the same words the agents read before it.
const natureHints = () => ({
    analysis: t('An analysis or a proposal: it says what was meant to be done, not what the code does.'),
    guide: t('A guide: it explains how something works or how to do it, but it may have fallen behind the code.'),
    report: t('A report of something past, as of its last change: it does not describe how things are today.'),
});
const natureHint = computed(() => natureHints()[props.document.repo?.nature] ?? t('It may not describe the code as it is today.'));

function setNature(event) {
    router.post(`${base.value}/nature`, { nature: event.target.value || null }, { preserveScroll: true });
}

function archive(restore = false) {
    if (!restore && !confirm(t('Archive this document? It stays readable and can be restored.'))) return;
    router.post(`${base.value}/archive`, restore ? { restore: 1 } : {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="document.title" />

    <div class="crumbs">
        <Link href="/documents">{{ t('Documents') }}</Link><span class="sep">/</span>
        <Link :href="`/documents?scope=${document.scope}`">{{ document.scopeName }}</Link><span class="sep">/</span>
        <span>{{ document.slug }}</span>
    </div>

    <div class="head">
        <div style="min-width: 0; flex: 1">
            <h1 :class="{ long: document.title.length > 70 }">{{ document.title }}</h1>
            <p class="lead">{{ document.description }}</p>
            <div class="actions" style="margin-top: 12px">
                <button type="button" :class="['copy-addr', { done: copied }]" :title="t('Copy the address')" @click="copyAddress">
                    <span class="addr">{{ document.scope }}/<b>{{ document.slug }}</b></span> <Icon :name="copied ? 'check' : 'copy'" size="sm" />
                </button>
                <span class="chip">{{ document.extension }}</span>
                <span v-if="document.repo" :class="['chip', 'nature', document.repo.nature ?? 'other']" :title="natureHint">{{ document.repo.natureLabel }}</span>
                <span v-if="document.archivedAt" class="chip archived">{{ t('archived :date', { date: shortDate(document.archivedAt) }) }}</span>
            </div>
        </div>
        <div class="actions">
            <a v-if="document.downloadUrl" class="btn primary" :href="document.downloadUrl"><Icon name="download" size="sm" /> {{ t('Download') }}</a>
            <a v-if="document.repo" class="btn" :href="document.repo.url" target="_blank" rel="noopener"><Icon name="external" size="sm" /> {{ t('Edit in the repository') }}</a>
            <template v-else-if="user?.canWrite">
                <Link v-if="!document.archivedAt" :class="['btn', { primary: document.kind === 'text' }]" :href="`${base}/edit`">
                    <Icon :name="document.kind === 'file' ? 'upload' : 'edit'" size="sm" /> {{ document.kind === 'file' ? t('New version') : t('Edit') }}
                </Link>
                <button v-if="document.archivedAt" type="button" class="btn" @click="archive(true)"><Icon name="restore" size="sm" /> {{ t('Restore') }}</button>
                <button v-else type="button" class="btn ghost" @click="archive()"><Icon name="archive" size="sm" /> {{ t('Archive') }}</button>
            </template>
        </div>
    </div>

    <div v-if="document.repo" class="notice repo-notice">
        <Icon name="git" />
        <div>
            {{ t('From the repository') }} <b>{{ document.repo.name }}</b> ({{ t('branch :branch', { branch: document.repo.branch }) }}), <code>{{ document.repo.path }}</code><template v-if="document.repo.updatedAt">, {{ t('changed in the repository on :date', { date: shortDate(document.repo.updatedAt) }) }}</template>.
            {{ natureHint }} {{ t('Mizarel updates it by itself every night: edit it in the repository.') }}
        </div>
    </div>

    <div class="with-rail">
        <div>
            <template v-if="document.kind === 'file'">
                <template v-if="document.view === 'image'">
                    <h2 class="section" style="margin-top: 0"><Icon name="eye" size="sm" /> {{ t('Image') }} <span class="section-note">· {{ t('the agents only see the title and description') }}</span></h2>
                    <div class="card image-view"><img :src="document.inlineUrl" :alt="document.title" /></div>
                </template>
                <div v-else-if="!document.view" class="notice"><Icon name="alert" /><div>{{ t('No text could be extracted from this file: the agents only see the title and description, and can give the link to download it.') }}</div></div>
                <template v-else-if="tabbed">
                    <h2 class="section" style="margin-top: 0"><Icon name="eye" size="sm" /> {{ t('Content') }}</h2>
                    <div class="card editor-box">
                        <div class="editor-tabs">
                            <button type="button" :class="{ on: tab === 'preview' }" @click="tab = 'preview'"><Icon :name="preview.icon" size="sm" /> {{ preview.label }}</button>
                            <button type="button" :class="{ on: tab === 'text' }" @click="tab = 'text'"><Icon name="file" size="sm" /> {{ t('Text') }}</button>
                            <span class="hint">{{ hint }}</span>
                            <template v-if="document.view === 'pdf' && tab === 'preview'">
                                <button type="button" class="tab-action" :title="t('Read the PDF full screen')" @click="fullscreen"><Icon name="expand" size="sm" /> {{ t('Full screen') }}</button>
                                <a class="tab-action" :href="fullUrl" target="_blank" rel="noopener" :title="t('Open the PDF in a new tab')"><Icon name="external" size="sm" /> {{ t('Open in a tab') }}</a>
                            </template>
                        </div>
                        <template v-if="tab === 'preview'">
                            <CsvTable v-if="document.view === 'table'" :url="`${base}/rows`" />
                            <Prose v-else-if="document.view === 'markdown'" :html="document.html" bare />
                            <iframe v-else-if="document.view === 'pdf'" ref="pdfFrame" class="pdf-view" :src="pdfUrl" :title="document.title"></iframe>
                        </template>
                        <div v-else-if="!document.length" class="csv-empty">{{ t('No text could be extracted from this PDF, maybe because it is a scan: the agents only see the title and description.') }}</div>
                        <CodeView v-else :text="document.body" :truncated="document.bodyTruncated" />
                    </div>
                </template>
                <template v-else>
                    <h2 class="section" style="margin-top: 0"><Icon name="eye" size="sm" /> {{ t('Extracted text') }} <span class="section-note">· {{ t('this is what the agents read') }}</span></h2>
                    <div class="card code-card"><CodeView :text="document.body" :language="document.language" :truncated="document.bodyTruncated" /></div>
                </template>
            </template>
            <Prose v-else :html="document.html" />

            <h2 class="section"><Icon name="history" size="sm" /> {{ t('Versions') }}</h2>
            <div class="card pad">
                <ol class="timeline">
                    <li class="tl now">
                        <span class="dot"><Icon name="check" /></span>
                        <div class="what"><b>{{ t('Version :n', { n: document.version }) }}</b>, {{ t('the current one') }} <span v-if="document.note" class="hint" style="display: inline">· {{ document.note }}</span></div>
                        <div class="when"><Author :author="document.author" /> · <Ago :at="document.updatedAt" /></div>
                    </li>
                    <li v-for="version in versions" :key="version.version" class="tl">
                        <span class="dot"><Icon name="history" /></span>
                        <div class="what"><b>{{ t('Version :n', { n: version.version }) }}</b> <span v-if="version.note" class="hint" style="display: inline">· {{ version.note }}</span></div>
                        <div class="when"><Author :author="version.author" /> · <Ago :at="version.writtenAt" /> · {{ replacedBy(version) }}</div>
                        <a v-if="version.downloadUrl" class="btn sm" style="margin-top: 8px" :href="version.downloadUrl"><Icon name="download" size="sm" /> {{ version.fileName }}</a>
                        <details v-else-if="version.html">
                            <summary><Icon name="eye" size="sm" /> {{ t('Text of this version') }}</summary>
                            <Prose :html="version.html" style="margin-top: 8px" />
                        </details>
                    </li>
                </ol>
            </div>
        </div>

        <aside class="rail">
            <div class="card">
                <div class="card-title">{{ t('Details') }}</div>
                <dl class="meta-list">
                    <dt>{{ t('Scope') }}</dt><dd><Link :href="`/documents?scope=${document.scope}`">{{ document.scopeName }}</Link></dd>
                    <template v-if="document.kind === 'file'">
                        <dt>{{ t('File') }}</dt><dd>{{ document.fileName }}</dd>
                        <dt>{{ t('Size') }}</dt><dd>{{ fileSize(document.size) }}</dd>
                    </template>
                    <dt>{{ t('Text') }}</dt><dd>{{ t(':n characters', { n: number(document.length) }) }}</dd>
                    <dt>{{ t('Version') }}</dt><dd>{{ document.version }}</dd>
                    <dt>{{ t('Updated') }}</dt><dd><Ago :at="document.updatedAt" /></dd>
                    <dt>{{ t('By') }}</dt><dd>{{ document.author.name }}</dd>
                </dl>
            </div>
            <div v-if="document.repo" class="card">
                <div class="card-title"><Icon name="git" size="sm" /> {{ t('Repository') }}</div>
                <dl class="meta-list">
                    <dt>{{ t('Repository') }}</dt><dd>{{ document.repo.name }}</dd>
                    <dt>{{ t('Branch') }}</dt><dd>{{ document.repo.branch }}</dd>
                    <dt>{{ t('Updated') }}</dt><dd>{{ document.repo.updatedAt ? shortDate(document.repo.updatedAt) : '—' }}</dd>
                    <dt>{{ t('Type') }}</dt>
                    <dd v-if="user?.isAdmin">
                        <select class="input nature-select" :value="document.repo.nature ?? ''" :title="t('If the rule got it wrong: your choice stays even after the nightly updates')" @change="setNature">
                            <option value="analysis">{{ t('Analysis or proposal') }}</option>
                            <option value="guide">{{ t('Guide') }}</option>
                            <option value="report">{{ t('Report') }}</option>
                            <option value="">{{ t('Document') }}</option>
                        </select>
                    </dd>
                    <dd v-else>{{ document.repo.natureLabel }}</dd>
                </dl>
                <p class="hint" style="margin: 10px 0 0">{{ document.repo.natureLocked ? t('Type chosen by an admin.') : t('Type worked out from the folder and the file name.') }}</p>
            </div>
            <div class="card">
                <div class="card-title"><Icon name="backlink" size="sm" /> {{ t('Cited in') }}</div>
                <ul v-if="citedBy.length" class="links-list">
                    <li v-for="item in citedBy" :key="item.address"><Link :href="item.url" :title="item.title"><Icon :name="item.kind === 'task' ? 'board' : 'backlink'" size="sm" /> {{ item.address }}</Link></li>
                </ul>
                <p v-else class="hint" style="margin: 0">{{ t('No entry cites it.') }}</p>
            </div>
        </aside>
    </div>
</template>
