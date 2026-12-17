<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Ago from '../../components/Ago.vue';
import CopyButton from '../../components/CopyButton.vue';
import { ROLES, initials, shortDate } from '../../lib/format.js';

const props = defineProps({ users: Array, roles: Array, invite: Object });

// The message to paste in Teams along with the link.
const inviteMessage = computed(() => props.invite
    ? `Ciao ${props.invite.name.split(' ')[0]}, ti ho aggiunto a Mizarel, la memoria comune dello sviluppo: con questo link scegli la password e colleghi il tuo agente (vale fino al ${shortDate(props.invite.expiresAt)}).\n${props.invite.url}`
    : '');
const me = computed(() => usePage().props.auth.user);

// One editable row per person: role and active, saved with «Salva».
const rows = reactive({});
watch(() => props.users, (users) => {
    users.forEach((u) => (rows[u.id] = { role: u.role, is_active: u.isActive }));
}, { immediate: true });

const dirty = (user) => rows[user.id].role !== user.role || rows[user.id].is_active !== user.isActive;
const saveRow = (user) => router.put(`/admin/utenti/${user.id}`, { role: rows[user.id].role, is_active: rows[user.id].is_active ? 1 : 0 }, { preserveScroll: true });

function newInvite(user) {
    if (!confirm(`Creare un nuovo invito per ${user.name}? Con il link sceglierà una password nuova; un invito precedente smette di funzionare.`)) return;
    router.post(`/admin/utenti/${user.id}/invito`, {}, { preserveScroll: true });
}

const recent = (iso) => iso && Date.now() - new Date(iso) < 7 * 86400000;

const form = useForm({ name: '', email: '', role: 'writer' });
const add = () => form.post('/admin/utenti', { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <Head title="Persone" />

    <div class="head">
        <div>
            <h1>Persone</h1>
            <p class="lead"><strong>Admin</strong> fa tutto, persone e ambiti compresi. <strong>Scrittura</strong> legge e scrive voci e documenti. <strong>Lettura</strong> legge soltanto, e il suo agente non vede gli strumenti che scrivono. Chi viene disattivato non entra più e la sua chiave smette di funzionare.</p>
        </div>
    </div>

    <div v-if="invite" class="notice">
        <Icon name="mail" />
        <div style="flex: 1; min-width: 0">
            Invito per <strong>{{ invite.name }}</strong>, valido fino al {{ shortDate(invite.expiresAt) }}. Il link si vede solo adesso: mandaglielo su Teams, con il link sceglierà la sua password.
            <div class="snippet-box" style="margin: 10px 0 0">
                <pre>{{ inviteMessage }}</pre>
                <CopyButton :text="inviteMessage" label="Copia il messaggio" />
            </div>
        </div>
    </div>

    <div class="card" style="overflow-x: auto">
        <table class="table">
            <thead><tr><th>Persona</th><th>Agente</th><th>Ruolo</th><th></th></tr></thead>
            <tbody>
                <tr v-for="user in users" :key="user.id" :style="user.isActive ? '' : 'opacity: .55'">
                    <td>
                        <div class="person">
                            <span class="avatar sm">{{ initials(user.name) }}</span>
                            <div><strong>{{ user.name }}</strong><span v-if="user.id === me.id" class="chip" style="margin-left: 6px">tu</span><small>{{ user.email }}</small></div>
                        </div>
                    </td>
                    <td class="hint" style="margin: 0">
                        <span v-if="user.lastUsedAt" class="status-line" style="font-size: 13px; white-space: nowrap"><span :class="['pulse', { on: recent(user.lastUsedAt) }]"></span> <Ago :at="user.lastUsedAt" /></span>
                        <span v-else-if="user.invitePending" class="chip always"><Icon name="mail" size="sm" /> invito fino al {{ shortDate(user.inviteExpiresAt) }}</span>
                        <span v-else>non collegato</span>
                        <div v-if="user.written">{{ user.written }} {{ user.written === 1 ? 'voce firmata' : 'voci firmate' }}</div>
                    </td>
                    <td>
                        <div class="inline-form">
                            <select v-model="rows[user.id].role" class="input">
                                <option v-for="role in roles" :key="role" :value="role">{{ ROLES[role] }}</option>
                            </select>
                            <label class="check"><input v-model="rows[user.id].is_active" type="checkbox"> attivo</label>
                            <button type="button" :class="['btn', 'sm', { primary: dirty(user) }]" :disabled="!dirty(user)" @click="saveRow(user)">Salva</button>
                        </div>
                    </td>
                    <td style="text-align: right">
                        <button type="button" class="btn sm ghost" title="Un link per scegliere la password: per chi entra la prima volta o l'ha dimenticata" @click="newInvite(user)"><Icon name="mail" size="sm" /> Nuovo invito</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <h2 class="section"><Icon name="plus" size="sm" /> Aggiungi una persona</h2>
    <form class="card pad" @submit.prevent="add">
        <div class="grid-3">
            <div class="field"><label for="name">Nome e cognome</label><input id="name" v-model="form.name" class="input" type="text" required></div>
            <div class="field"><label for="email">Email</label><input id="email" v-model="form.email" class="input" type="email" required placeholder="nome.cognome@example.com"></div>
            <div class="field">
                <label for="role">Ruolo</label>
                <select id="role" v-model="form.role" class="input">
                    <option v-for="role in roles" :key="role" :value="role">{{ ROLES[role] }}</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="plus" size="sm" /> Aggiungi</button>
        <span class="hint" style="margin-left: 10px">Ricevi un link d'invito da mandargli: con quello sceglie la sua password.</span>
    </form>
</template>
