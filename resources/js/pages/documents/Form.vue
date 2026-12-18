<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import MarkdownEditor from '../../components/MarkdownEditor.vue';
import { fileSize } from '../../lib/format.js';
import { t } from '../../lib/i18n.js';

const props = defineProps({ document: Object, scope: String, mode: String, maxUploadMb: Number });
const scopes = computed(() => usePage().props.navScopes ?? []);
const isFile = computed(() => props.mode === 'file');

const heading = computed(() => (props.document
    ? (isFile.value ? t('New version of the file') : t('Edit the document'))
    : (isFile.value ? t('Upload a file') : t('Write a document'))));

const form = useForm({
    scope: props.document?.scope ?? props.scope,
    slug: '',
    title: props.document?.title ?? '',
    description: props.document?.description ?? '',
    mode: props.mode,
    body: props.document?.kind === 'text' ? props.document.body : '',
    file: null,
    note: '',
    version: props.document?.version ?? null,
});

const back = computed(() => (props.document ? `/documents/${props.document.scope}/${props.document.slug}` : '/documents'));
const over = ref(false);
const picker = ref(null);

function pick(files) {
    if (files?.length) form.file = files[0];
}

function drop(event) {
    over.value = false;
    pick(event.dataTransfer.files);
}

function save() {
    if (form.processing) return;
    if (isFile.value && !form.file) {
        form.setError('file', props.document ? t('Choose the file for the new version.') : t('Choose the file to upload.'));
        return;
    }
    const options = { forceFormData: isFile.value };
    if (props.document) {
        // A file needs multipart: sent as POST with the method spoofed, which Laravel understands.
        form.transform((data) => ({ ...data, _method: 'put' })).post(back.value, options);
    } else {
        form.post('/documents', options);
    }
}
</script>

<template>
    <Head :title="heading" />

    <div class="crumbs">
        <Link href="/documents">{{ t('Documents') }}</Link><span class="sep">/</span>
        <template v-if="document"><Link :href="back">{{ document.address }}</Link><span class="sep">/</span><span>{{ isFile ? t('new version') : t('edit') }}</span></template>
        <span v-else>{{ isFile ? t('upload') : t('new document') }}</span>
    </div>

    <div class="head">
        <div>
            <h1>{{ heading }}</h1>
            <p class="lead">
                <template v-if="isFile">{{ t('PDF, Word (.docx), OpenDocument (.odt) and text files: the text is extracted so the agents can search and read it. Up to :size MB.', { size: maxUploadMb }) }}</template>
                <template v-else>{{ t('In Markdown, for long texts: analyses, specs, procedures, handovers. Never passwords, keys or tokens.') }}</template>
            </p>
        </div>
    </div>

    <form @submit.prevent="save">
        <div class="with-rail">
            <div>
                <div class="field">
                    <label for="title">{{ t('Title') }}</label>
                    <input id="title" v-model="form.title" class="input" type="text" required maxlength="200">
                </div>
                <div class="field">
                    <label for="description">{{ t('What it is about, in one line') }}</label>
                    <input id="description" v-model="form.description" class="input" type="text" required maxlength="300">
                </div>

                <div v-if="isFile" :class="['dropzone', { over }]" @click="picker.click()" @dragenter.prevent="over = true" @dragover.prevent="over = true" @dragleave.prevent="over = false" @drop.prevent="drop">
                    <Icon name="upload" size="lg" />
                    <strong>{{ t('Drop the file here, or click to choose it') }}</strong>
                    <span class="hint" style="margin: 0">{{ t('PDF, DOCX, ODT, MD, TXT, CSV, JSON… up to :size MB', { size: maxUploadMb }) }}</span>
                    <span v-if="form.file" class="name">{{ form.file.name }} · {{ fileSize(form.file.size) }}</span>
                    <input ref="picker" type="file" @change="pick($event.target.files)">
                </div>
                <div v-if="isFile && form.errors.file" class="errors" style="margin-top: 10px"><Icon name="alert" /><div>{{ form.errors.file }}</div></div>
                <progress v-if="form.progress" :value="form.progress.percentage" max="100" style="width: 100%; margin-top: 10px"></progress>

                <MarkdownEditor v-if="!isFile" v-model="form.body" :hint="t('Markdown · Ctrl+S saves')" @save="save" />
            </div>

            <aside class="rail">
                <div class="card">
                    <template v-if="!document">
                        <div class="field">
                            <label for="scope">{{ t('Scope') }}</label>
                            <select id="scope" v-model="form.scope" class="input">
                                <option v-for="item in scopes" :key="item.key" :value="item.key">{{ item.parent ? '↳ ' : '' }}{{ item.name }} · {{ item.key }}</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="slug">{{ t('Name in the address') }}</label>
                            <input id="slug" v-model="form.slug" class="input mono" type="text" pattern="[a-z0-9][a-z0-9\-]{0,79}" :placeholder="t('taken from the title')">
                        </div>
                    </template>
                    <div class="field" style="margin-bottom: 0">
                        <label for="note">{{ document ? t('What changes in this version') : t('What changes') }}</label>
                        <input id="note" v-model="form.note" class="input" type="text" maxlength="300" :placeholder="t('optional')">
                    </div>
                </div>
                <div class="actions">
                    <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="check" size="sm" /> {{ form.processing ? t('Saving…') : t('Save') }}</button>
                    <Link class="btn ghost" :href="back">{{ t('Cancel') }}</Link>
                </div>
            </aside>
        </div>
    </form>
</template>
