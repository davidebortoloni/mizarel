<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import MarkdownEditor from '../../components/MarkdownEditor.vue';
import { TYPES } from '../../lib/format.js';

const props = defineProps({ entry: Object, scope: String, types: Array });
const scopes = computed(() => usePage().props.navScopes ?? []);

const form = useForm({
    scope: props.entry?.scope ?? props.scope,
    name: props.entry?.name ?? '',
    type: props.entry?.type ?? 'technical',
    description: props.entry?.description ?? '',
    body: props.entry?.body ?? '',
    always: props.entry?.always ?? false,
    position: props.entry?.position ?? 100,
    version: props.entry?.version ?? null,
});

const back = computed(() => (props.entry ? `/entries/${props.entry.scope}/${props.entry.name}` : '/entries'));

function save() {
    if (form.processing) return;
    if (props.entry) form.put(`/entries/${props.entry.scope}/${props.entry.name}`);
    else form.post('/entries');
}
</script>

<template>
    <Head :title="entry ? t('Edit :address', { address: entry.address }) : t('New entry')" />

    <div class="crumbs">
        <Link href="/entries">{{ t('Entries') }}</Link><span class="sep">/</span>
        <template v-if="entry"><Link :href="back">{{ entry.address }}</Link><span class="sep">/</span><span>{{ t('edit') }}</span></template>
        <span v-else>{{ t('new') }}</span>
    </div>

    <div class="head">
        <div>
            <h1>{{ entry ? t('Edit the entry') : t('New entry') }}</h1>
            <p class="lead">{{ t('One entry per fact, written for your colleagues, with absolute dates. Never passwords, keys or tokens: write where they are kept, not their value.') }}</p>
        </div>
    </div>

    <form @submit.prevent="save">
        <div class="with-rail">
            <div>
                <div class="field">
                    <label for="description">{{ t('What it is about, in one line') }}</label>
                    <input id="description" v-model="form.description" class="input" type="text" required maxlength="300" :placeholder="t('For example: how to make a release')">
                    <div class="hint">{{ t('It goes into the index every agent gets at the start: it should make clear when to read the entry.') }}</div>
                </div>
                <MarkdownEditor v-model="form.body" :hint="t('Markdown · addresses like general/code-style become links · Ctrl+S saves')" @save="save" />
            </div>

            <aside class="rail">
                <div class="card">
                    <div class="field">
                        <label for="scope">{{ t('Scope') }}</label>
                        <select id="scope" v-model="form.scope" class="input">
                            <option v-for="item in scopes" :key="item.key" :value="item.key">{{ item.parent ? '↳ ' : '' }}{{ item.name }} · {{ item.key }}</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="name">{{ t('Name') }}</label>
                        <input id="name" v-model="form.name" class="input mono" type="text" required pattern="[a-z0-9][a-z0-9\-]{0,79}" :placeholder="t('how-to-release')">
                        <div class="hint">{{ t('Lowercase letters, digits and hyphens.') }}<template v-if="entry"> {{ t('Changing it, or changing the scope, moves the entry.') }}</template></div>
                    </div>
                    <div class="field">
                        <label for="type">{{ t('Type') }}</label>
                        <select id="type" v-model="form.type" class="input">
                            <option v-for="type in types" :key="type" :value="type">{{ TYPES[type]?.label ?? type }}</option>
                        </select>
                        <div class="hint">{{ TYPES[form.type]?.hint }}</div>
                    </div>
                    <div class="field">
                        <label class="check"><input v-model="form.always" type="checkbox"> <Icon name="star" size="sm" /> {{ t('Always loaded') }}</label>
                        <div class="hint">{{ t('Every agent gets the full text at the start. Only for a few short rules.') }}</div>
                    </div>
                    <div class="field" style="margin-bottom: 0">
                        <label for="position">{{ t('Order') }}</label>
                        <input id="position" v-model="form.position" class="input" type="number" min="0" max="65535">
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
