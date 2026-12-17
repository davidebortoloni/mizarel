<script setup>
// Source, configuration or plain text with line numbers, and colors when the language is known.
// Loaded only on the pages that need it (highlight.js stays out of the main bundle).
import { computed } from 'vue';
import hljs from 'highlight.js/lib/core';
import json from 'highlight.js/lib/languages/json';
import yaml from 'highlight.js/lib/languages/yaml';
import ini from 'highlight.js/lib/languages/ini';
import nginx from 'highlight.js/lib/languages/nginx';
import sql from 'highlight.js/lib/languages/sql';
import php from 'highlight.js/lib/languages/php';
import javascript from 'highlight.js/lib/languages/javascript';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import css from 'highlight.js/lib/languages/css';
import bash from 'highlight.js/lib/languages/bash';

const languages = { json, yaml, ini, nginx, sql, php, javascript, typescript, xml, css, bash };
for (const [name, definition] of Object.entries(languages)) {
    if (!hljs.getLanguage(name)) hljs.registerLanguage(name, definition);
}

const props = defineProps({
    text: { type: String, required: true },
    language: { type: String, default: null },
    truncated: { type: Boolean, default: false },
});

// A JSON written on one line (an API answer, a source map) is laid out to be read.
const source = computed(() => {
    if (props.language === 'json' && props.text.length < 2_000_000 && props.text.split('\n').length < 5) {
        try {
            return JSON.stringify(JSON.parse(props.text), null, 2);
        } catch {
            // not valid JSON (maybe cut short): shown as it is
        }
    }
    return props.text;
});

const html = computed(() => {
    if (!props.language) return null;
    try {
        if (props.language === 'conf') {
            return hljs.highlightAuto(source.value, ['nginx', 'ini', 'bash', 'json']).value;
        }
        return hljs.highlight(source.value, { language: props.language, ignoreIllegals: true }).value;
    } catch {
        return null;
    }
});

const lines = computed(() => source.value.split('\n').length);
</script>

<template>
    <div class="code-view">
        <div class="gutter" aria-hidden="true"><span v-for="n in lines" :key="n">{{ n }}</span><span v-if="truncated">…</span></div>
        <pre class="hljs" v-if="html" v-html="html"></pre>
        <pre v-else>{{ source }}</pre>
    </div>
</template>
