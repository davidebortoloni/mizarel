<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Ago from '../../components/Ago.vue';
import CopyButton from '../../components/CopyButton.vue';
import { ROLES, initials, plural, shortDate } from '../../lib/format.js';
import { t } from '../../lib/i18n.js';

const props = defineProps({ users: Array, roles: Array, invite: Object, memoryLanguage: String });

// The message to paste in Teams along with the link.
const inviteMessage = computed(() => props.invite
    ? `${t('Hi :name, I added you to Mizarel, where our team and its agents keep what we know and what we are working on: with this link you choose your password and connect your agent (valid until :date).', { name: props.invite.name.split(' ')[0], date: shortDate(props.invite.expiresAt) })}\n${props.invite.url}`
    : '');
const me = computed(() => usePage().props.auth.user);

// One editable row per person: role and active, saved with «Save».
const rows = reactive({});
watch(() => props.users, (users) => {
    users.forEach((u) => (rows[u.id] = { role: u.role, is_active: u.isActive }));
}, { immediate: true });

const dirty = (user) => rows[user.id].role !== user.role || rows[user.id].is_active !== user.isActive;
const saveRow = (user) => router.put(`/admin/users/${user.id}`, { role: rows[user.id].role, is_active: rows[user.id].is_active ? 1 : 0 }, { preserveScroll: true });

function newInvite(user) {
    if (!confirm(t('Create a new invitation for :name? With the link they will choose a new password; any earlier invitation stops working.', { name: user.name }))) return;
    router.post(`/admin/users/${user.id}/invite`, {}, { preserveScroll: true });
}

const recent = (iso) => iso && Date.now() - new Date(iso) < 7 * 86400000;

const form = useForm({ name: '', email: '', role: 'writer' });
const add = () => form.post('/admin/users', { preserveScroll: true, onSuccess: () => form.reset() });

// The one language the agents write the memory in, whatever language they talk to each person in.
const locales = computed(() => usePage().props.locales ?? {});
const language = ref(props.memoryLanguage ?? 'en');
watch(() => props.memoryLanguage, (value) => (language.value = value ?? 'en'));
const saveLanguage = () => router.put('/admin/settings', { memory_language: language.value }, { preserveScroll: true });
</script>

<template>
    <Head :title="t('People')" />

    <div class="head">
        <div>
            <h1>{{ t('People') }}</h1>
            <p class="lead">
                <strong>{{ t('Admin') }}</strong> {{ t('does everything, people and scopes included.') }}
                <strong>{{ t('Writer') }}</strong> {{ t('reads and writes entries and documents.') }}
                <strong>{{ t('Reader') }}</strong> {{ t('only reads, and their agent does not see the tools that write.') }}
                {{ t('Anyone who is deactivated can no longer sign in, and their key stops working.') }}
            </p>
        </div>
    </div>

    <div v-if="invite" class="notice">
        <Icon name="mail" />
        <div style="flex: 1; min-width: 0">
            {{ t('Invitation for') }} <strong>{{ invite.name }}</strong>, {{ t('valid until :date. The link is shown only now: send it to them on Teams, and with it they will choose their password.', { date: shortDate(invite.expiresAt) }) }}
            <div class="snippet-box" style="margin: 10px 0 0">
                <pre>{{ inviteMessage }}</pre>
                <CopyButton :text="inviteMessage" :label="t('Copy the message')" />
            </div>
        </div>
    </div>

    <div class="card" style="overflow-x: auto">
        <table class="table">
            <thead><tr><th>{{ t('Person') }}</th><th>{{ t('Agent') }}</th><th>{{ t('Role') }}</th><th></th></tr></thead>
            <tbody>
                <tr v-for="user in users" :key="user.id" :style="user.isActive ? '' : 'opacity: .55'">
                    <td>
                        <div class="person">
                            <span class="avatar sm">{{ initials(user.name) }}</span>
                            <div><strong>{{ user.name }}</strong><span v-if="user.id === me.id" class="chip" style="margin-left: 6px">{{ t('you') }}</span><small>{{ user.email }}</small></div>
                        </div>
                    </td>
                    <td class="hint" style="margin: 0">
                        <span v-if="user.lastUsedAt" class="status-line" style="font-size: 13px; white-space: nowrap"><span :class="['pulse', { on: recent(user.lastUsedAt) }]"></span> <Ago :at="user.lastUsedAt" /></span>
                        <span v-else-if="user.invitePending" class="chip always"><Icon name="mail" size="sm" /> {{ t('invitation open until :date', { date: shortDate(user.inviteExpiresAt) }) }}</span>
                        <span v-else>{{ t('not connected') }}</span>
                        <div v-if="user.written">{{ plural(user.written, t('entry written'), t('entries written')) }}</div>
                    </td>
                    <td>
                        <div class="inline-form">
                            <select v-model="rows[user.id].role" class="input">
                                <option v-for="role in roles" :key="role" :value="role">{{ ROLES[role] }}</option>
                            </select>
                            <label class="check"><input v-model="rows[user.id].is_active" type="checkbox"> {{ t('active') }}</label>
                            <button type="button" :class="['btn', 'sm', { primary: dirty(user) }]" :disabled="!dirty(user)" @click="saveRow(user)">{{ t('Save') }}</button>
                        </div>
                    </td>
                    <td style="text-align: right">
                        <button type="button" class="btn sm ghost" :title="t('A link to choose the password: for people signing in for the first time or who forgot it')" @click="newInvite(user)"><Icon name="mail" size="sm" /> {{ t('New invitation') }}</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <h2 class="section"><Icon name="plus" size="sm" /> {{ t('Add a person') }}</h2>
    <form class="card pad" @submit.prevent="add">
        <div class="grid-3">
            <div class="field"><label for="name">{{ t('Full name') }}</label><input id="name" v-model="form.name" class="input" type="text" required></div>
            <div class="field"><label for="email">{{ t('Email') }}</label><input id="email" v-model="form.email" class="input" type="email" required :placeholder="t('first.last@example.com')"></div>
            <div class="field">
                <label for="role">{{ t('Role') }}</label>
                <select id="role" v-model="form.role" class="input">
                    <option v-for="role in roles" :key="role" :value="role">{{ ROLES[role] }}</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="plus" size="sm" /> {{ t('Add') }}</button>
        <span class="hint" style="margin-left: 10px">{{ t('You get an invitation link to send them: with it they choose their password.') }}</span>
    </form>

    <h2 class="section"><Icon name="book" size="sm" /> {{ t('Memory language') }}</h2>
    <form class="card pad" @submit.prevent="saveLanguage">
        <div class="inline-form">
            <select id="memory-language" v-model="language" class="input" :aria-label="t('Memory language')">
                <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
            </select>
            <button type="submit" :class="['btn', 'sm', { primary: language !== props.memoryLanguage }]" :disabled="language === props.memoryLanguage">{{ t('Save') }}</button>
        </div>
        <p class="hint" style="margin: 10px 0 0">{{ t('Agents write every entry in this language, whatever language they talk to each person in. Each person picks the language of their interface in their account.') }}</p>
    </form>
</template>
