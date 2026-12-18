<script setup>
// Markdown editor: write / preview (rendered by the server, exactly like the pages), Tab indents, Ctrl+S saves.
import { ref } from 'vue';
import Icon from './Icon.vue';
import { t } from '../lib/i18n.js';

const model = defineModel({ type: String, default: '' });
const emit = defineEmits(['save']);
defineProps({ hint: { type: String, default: '' } });

const tab = ref('write');
const preview = ref('');
const area = ref(null);

// The XSRF-TOKEN cookie is refreshed by every response, so it is valid even after logging in again.
function xsrf() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

const unavailable = () => `<p class="hint">${t('Preview not available.')}</p>`;

async function showPreview() {
    tab.value = 'preview';
    preview.value = `<p class="hint">${t('Preview…')}</p>`;
    try {
        const response = await fetch('/preview', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf(), Accept: 'text/html' },
            // The field itself: always the latest text, even before the model has caught up.
            body: JSON.stringify({ body: area.value?.value ?? model.value }),
        });
        preview.value = response.ok ? await response.text() : unavailable();
    } catch {
        preview.value = unavailable();
    }
}

function showWrite() {
    tab.value = 'write';
    requestAnimationFrame(() => area.value?.focus());
}

function keydown(event) {
    if (event.key === 'Tab' && !event.shiftKey) {
        event.preventDefault();
        const el = event.target;
        el.setRangeText('  ', el.selectionStart, el.selectionEnd, 'end');
        model.value = el.value;
    }
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        emit('save');
    }
}
</script>

<template>
    <div class="card editor-box">
        <div class="editor-tabs">
            <button type="button" :class="{ on: tab === 'write' }" @click="showWrite"><Icon name="edit" size="sm" /> {{ t('Write') }}</button>
            <button type="button" :class="{ on: tab === 'preview' }" @click="showPreview"><Icon name="eye" size="sm" /> {{ t('Preview') }}</button>
            <span class="hint">{{ hint }}</span>
        </div>
        <textarea v-show="tab === 'write'" ref="area" v-model="model" class="editor mono" spellcheck="true" @keydown="keydown"></textarea>
        <div v-show="tab === 'preview'" class="prose editor-preview" v-html="preview"></div>
    </div>
</template>
