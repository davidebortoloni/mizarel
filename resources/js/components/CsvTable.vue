<script setup>
// The rows of a CSV or TSV as a table, a page at a time; the filter runs on the server over the whole file.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Icon from './Icon.vue';
import { number } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const props = defineProps({ url: { type: String, required: true } });

const data = ref(null);
const filter = ref('');
const page = ref(1);
const loading = ref(false);
const failed = ref(false);
const scroller = ref(null);
let controller = null;
let timer = null;

async function load() {
    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    failed.value = false;

    try {
        const query = new URLSearchParams({ page: String(page.value) });
        if (filter.value.trim()) query.set('q', filter.value.trim());

        const response = await fetch(`${props.url}?${query}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (!response.ok) throw new Error(String(response.status));

        data.value = await response.json();
        page.value = data.value.page;
        if (scroller.value) scroller.value.scrollTop = 0;
    } catch (error) {
        if (error.name !== 'AbortError') failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(filter, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        page.value = 1;
        load();
    }, 250);
});

function go(to) {
    if (!data.value || to < 1 || to > data.value.pages || to === page.value) return;
    page.value = to;
    load();
}

onMounted(load);
onBeforeUnmount(() => {
    clearTimeout(timer);
    controller?.abort();
});

const columns = computed(() => {
    if (!data.value) return 0;
    return Math.max(data.value.header.length, ...data.value.rows.map((row) => row.cells.length), 1);
});

const header = computed(() => Array.from({ length: columns.value }, (_, i) => data.value?.header[i] ?? ''));

// A column is numeric when every filled cell of the page is a number: those go to the right.
const numeric = computed(() => {
    const flags = [];
    for (let i = 0; i < columns.value; i++) {
        const values = (data.value?.rows ?? []).map((row) => (row.cells[i] ?? '').trim()).filter((value) => value !== '');
        flags.push(values.length > 0 && values.every((value) => /^-?\d+(?:[.,]\d+)?$/.test(value)));
    }
    return flags;
});

const words = computed(() => filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean));

// The cell split into plain and marked parts, for the words of the filter.
function parts(text) {
    if (!words.value.length || !text) return [{ text, mark: false }];
    const escaped = words.value.map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    return text.split(new RegExp(`(${escaped.join('|')})`, 'gi')).filter((part) => part !== '').map((part) => ({
        text: part,
        mark: words.value.includes(part.toLowerCase()),
    }));
}

const summary = computed(() => {
    const d = data.value;
    if (!d) return '';
    if (words.value.length) {
        return d.matched === 0
            ? t('No rows out of :total', { total: number(d.total) })
            : d.matched === 1
                ? t(':count row out of :total', { count: number(d.matched), total: number(d.total) })
                : t(':count rows out of :total', { count: number(d.matched), total: number(d.total) });
    }
    const from = (d.page - 1) * d.perPage + 1;
    const to = Math.min(d.page * d.perPage, d.matched);
    return d.total === 0 ? t('No rows') : t('Rows :from–:to of :total', { from: number(from), to: number(to), total: number(d.total) });
});
</script>

<template>
    <div class="csv">
        <div class="csv-tools">
            <label class="csv-filter">
                <Icon name="search" size="sm" />
                <input v-model="filter" type="search" :placeholder="t('Filter the rows…')" :aria-label="t('Filter the rows')" />
            </label>
            <span class="csv-summary">{{ summary }}</span>
            <div v-if="data && data.pages > 1" class="csv-pager">
                <button type="button" class="btn sm" :disabled="page <= 1" :title="t('Previous page')" @click="go(page - 1)"><Icon name="chevron" size="sm" class="flip" /></button>
                <span>{{ number(page) }} / {{ number(data.pages) }}</span>
                <button type="button" class="btn sm" :disabled="page >= data.pages" :title="t('Next page')" @click="go(page + 1)"><Icon name="chevron" size="sm" /></button>
            </div>
        </div>

        <div v-if="failed" class="csv-empty">{{ t("I couldn't read the rows.") }} <button type="button" class="btn sm" @click="load">{{ t('Try again') }}</button></div>
        <div v-else-if="!data" class="csv-empty">{{ t('Loading the rows…') }}</div>
        <div v-else ref="scroller" :class="['csv-wrap', { loading }]">
            <table class="csv-table">
                <thead>
                    <tr>
                        <th class="n">#</th>
                        <th v-for="(name, i) in header" :key="i" :class="{ num: numeric[i] }">{{ name }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in data.rows" :key="row.n">
                        <td class="n">{{ row.n }}</td>
                        <td v-for="i in columns" :key="i" :class="{ num: numeric[i - 1] }" :title="(row.cells[i - 1] ?? '').length > 40 ? row.cells[i - 1] : null">
                            <template v-for="(part, k) in parts(row.cells[i - 1] ?? '')" :key="k"><mark v-if="part.mark">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="!data.rows.length" class="csv-empty">{{ t('No row contains «:text».', { text: filter.trim() }) }}</div>
        </div>
    </div>
</template>
