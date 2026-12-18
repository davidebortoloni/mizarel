<script setup>
import { computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import { ROLES, initials } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const page = usePage();
const user = computed(() => page.props.auth.user);
const locales = computed(() => page.props.locales ?? {});
const form = useForm({ current_password: '', password: '', password_confirmation: '' });

const save = () => form.put('/account/password', { onSuccess: () => form.reset() });

// Empty means: follow the language of the browser.
const changeLocale = (event) => router.put('/account/locale', { locale: event.target.value || null }, { preserveScroll: true });
</script>

<template>
    <Head :title="t('My account')" />

    <div class="head">
        <div style="display: flex; gap: 16px; align-items: center">
            <span class="avatar" style="width: 54px; height: 54px; font-size: 19px">{{ initials(user.name) }}</span>
            <div>
                <h1>{{ user.name }}</h1>
                <p class="lead" style="margin-top: 4px">{{ user.email }} · {{ ROLES[user.role] }}</p>
            </div>
        </div>
    </div>

    <div class="grid-2" style="gap: 16px; align-items: start">
        <form class="card pad" @submit.prevent="save">
            <div class="card-title"><Icon name="key" size="sm" /> {{ t('Change your password') }}</div>
            <div class="field">
                <label for="current_password">{{ t('Current password') }}</label>
                <input id="current_password" v-model="form.current_password" class="input" type="password" required autocomplete="current-password">
            </div>
            <div class="field">
                <label for="password">{{ t('New password') }}</label>
                <input id="password" v-model="form.password" class="input" type="password" required autocomplete="new-password" minlength="10">
                <div class="hint">{{ t('At least 10 characters.') }}</div>
            </div>
            <div class="field">
                <label for="password_confirmation">{{ t('Repeat the new password') }}</label>
                <input id="password_confirmation" v-model="form.password_confirmation" class="input" type="password" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="check" size="sm" /> {{ t('Change password') }}</button>
        </form>

        <div class="card pad">
            <div class="card-title"><Icon name="sparkle" size="sm" /> {{ t('Shortcuts') }}</div>
            <dl class="meta-list">
                <dt><kbd>/</kbd></dt><dd style="text-align: left">{{ t('search, from any page') }}</dd>
                <dt><kbd>Ctrl</kbd> <kbd>S</kbd></dt><dd style="text-align: left">{{ t('save an entry or a document while you write it') }}</dd>
                <dt><kbd>Esc</kbd></dt><dd style="text-align: left">{{ t('leave the search') }}</dd>
            </dl>
            <p class="hint" style="margin-top: 16px">{{ t('Switch between the light and dark theme with «Theme», at the bottom of the sidebar.') }}</p>
        </div>

        <div class="card pad">
            <div class="card-title"><Icon name="user" size="sm" /> {{ t('Language') }}</div>
            <div class="field">
                <select id="locale" class="input" :aria-label="t('Language')" :value="user.locale ?? ''" @change="changeLocale">
                    <option value="">{{ t('Same as the browser') }}</option>
                    <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                </select>
                <div class="hint">{{ t('The language of the interface. Your agent talks to you in the language you write to it.') }}</div>
            </div>
        </div>
    </div>
</template>
