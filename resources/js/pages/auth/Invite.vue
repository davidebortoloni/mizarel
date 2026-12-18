<script>
// The invitation page lives outside the app layout, like the login.
export default { layout: null };
</script>

<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Logo from '../../components/Logo.vue';

const props = defineProps({ token: String, person: Object });
const errors = computed(() => Object.values(usePage().props.errors ?? {}));
const form = useForm({ password: '', password_confirmation: '' });
const accept = () => form.post(`/invite/${props.token}`, { onFinish: () => form.reset() });
// The language of these pages, before signing in: saved in the session.
const locales = computed(() => usePage().props.locales ?? {});
const locale = computed(() => usePage().props.locale);
const setLocale = (value) => router.post('/locale', { locale: value }, { preserveScroll: true, preserveState: false });
</script>

<template>
    <Head :title="t('Invitation')" />

    <div class="login-wrap">
        <div class="login">
            <Logo class="logo-big" />
            <h1>Mizarel</h1>
            <p class="sub">{{ t('The memory and the work of the development team') }}</p>

            <div v-if="errors.length" class="errors"><Icon name="alert" /><div>{{ errors[0] }}</div></div>

            <template v-if="person">
                <form class="card" @submit.prevent="accept">
                    <p style="margin: 0 0 16px">{{ t('Hi') }} <strong>{{ person.name }}</strong>, {{ t('choose your password and you are in. You will sign in with') }} <strong>{{ person.email }}</strong>.</p>
                    <div class="field">
                        <label for="password">{{ t('Password') }}</label>
                        <input id="password" v-model="form.password" class="input" type="password" required minlength="10" autocomplete="new-password" autofocus>
                        <div class="hint">{{ t('At least 10 characters.') }}</div>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">{{ t('Repeat it') }}</label>
                        <input id="password_confirmation" v-model="form.password_confirmation" class="input" type="password" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn primary" :disabled="form.processing">{{ form.processing ? t('One moment…') : t('Enter Mizarel') }}</button>
                </form>
            </template>
            <div v-else class="card" style="text-align: center">
                <p style="margin: 0 0 14px">{{ t('This invitation is not valid or has expired. Ask a Mizarel admin for a new one.') }}</p>
                <Link class="btn" href="/login">{{ t('Go to sign in') }}</Link>
            </div>
            <div class="locale-picker" style="text-align: center; margin-top: 14px">
                <select class="input" style="width: auto; padding: 4px 8px; font-size: 13px; color: var(--ink-2)" :value="locale" :aria-label="t('Language')" @change="setLocale($event.target.value)">
                    <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                </select>
            </div>
        </div>
    </div>
</template>
