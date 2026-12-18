<script>
// The login page lives outside the app layout.
export default { layout: null };
</script>

<script setup>
import { computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Logo from '../../components/Logo.vue';

const form = useForm({ email: '', password: '', remember: false });
const errors = computed(() => Object.values(usePage().props.errors ?? {}));
const login = () => form.post('/login', { onFinish: () => form.reset('password') });
// The language of these pages, before signing in: saved in the session.
const locales = computed(() => usePage().props.locales ?? {});
const locale = computed(() => usePage().props.locale);
const setLocale = (value) => router.post('/locale', { locale: value }, { preserveScroll: true, preserveState: false });
</script>

<template>
    <Head :title="t('Sign in')" />

    <div class="login-wrap">
        <div class="login">
            <Logo class="logo-big" />
            <h1>Mizarel</h1>
            <p class="sub">{{ t('The memory and the work of the development team') }}</p>

            <div v-if="errors.length" class="errors"><Icon name="alert" /><div>{{ errors[0] }}</div></div>

            <form class="card" @submit.prevent="login">
                <div class="field">
                    <label for="email">{{ t('Email') }}</label>
                    <input id="email" v-model="form.email" class="input" type="email" required autofocus autocomplete="username" :placeholder="t('first.last@example.com')">
                </div>
                <div class="field">
                    <label for="password">{{ t('Password') }}</label>
                    <input id="password" v-model="form.password" class="input" type="password" required autocomplete="current-password">
                </div>
                <label class="check" style="margin-bottom: 16px"><input v-model="form.remember" type="checkbox"> {{ t('Remember me on this computer') }}</label>
                <button type="submit" class="btn primary" :disabled="form.processing">{{ form.processing ? t('Logging in…') : t('Log in') }}</button>
            </form>
            <p class="hint" style="text-align: center; margin-top: 16px">{{ t('Accounts are created by a Mizarel admin.') }}</p>
            <div class="locale-picker" style="text-align: center; margin-top: 14px">
                <select class="input" style="width: auto; padding: 4px 8px; font-size: 13px; color: var(--ink-2)" :value="locale" :aria-label="t('Language')" @change="setLocale($event.target.value)">
                    <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                </select>
            </div>
        </div>
    </div>
</template>
