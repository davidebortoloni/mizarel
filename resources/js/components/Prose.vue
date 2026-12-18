<script setup>
// Markdown rendered on the server (raw HTML escaped there). Here: a copy button
// on every code block, and links to other entries open without reloading.
import { onMounted, onUpdated, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { copy } from '../lib/format.js';
import { t } from '../lib/i18n.js';

// bare: without its own card, when it sits inside another one (the tabs of a document).
defineProps({ html: { type: String, required: true }, bare: { type: Boolean, default: false } });
const root = ref(null);

function decorate() {
    root.value?.querySelectorAll('pre').forEach((pre) => {
        if (pre.querySelector('.copy-code')) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'copy-code';
        button.textContent = t('Copy');
        button.addEventListener('click', async () => {
            await copy(pre.querySelector('code')?.innerText ?? pre.innerText);
            button.textContent = t('Copied');
            button.classList.add('done');
            setTimeout(() => {
                button.textContent = t('Copy');
                button.classList.remove('done');
            }, 1400);
        });
        pre.appendChild(button);
    });
}

function follow(event) {
    const link = event.target.closest('a');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
    const url = new URL(link.href, location.href);
    if (url.origin === location.origin && /^\/(entries|documents|tasks)\//.test(url.pathname) && !url.pathname.endsWith('/file')) {
        event.preventDefault();
        router.visit(url.pathname + url.search);
    }
}

onMounted(decorate);
onUpdated(decorate);
</script>

<template>
    <article ref="root" :class="['prose', { card: !bare }]" @click="follow" v-html="html"></article>
</template>
