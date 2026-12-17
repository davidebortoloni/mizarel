<script setup>
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import { ROLES, initials } from '../lib/format.js';

const user = computed(() => usePage().props.auth.user);
const form = useForm({ current_password: '', password: '', password_confirmation: '' });

const save = () => form.put('/account/password', { onSuccess: () => form.reset() });
</script>

<template>
    <Head title="Il mio account" />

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
            <div class="card-title"><Icon name="key" size="sm" /> Cambia la password</div>
            <div class="field">
                <label for="current_password">Password attuale</label>
                <input id="current_password" v-model="form.current_password" class="input" type="password" required autocomplete="current-password">
            </div>
            <div class="field">
                <label for="password">Nuova password</label>
                <input id="password" v-model="form.password" class="input" type="password" required autocomplete="new-password" minlength="10">
                <div class="hint">Almeno 10 caratteri.</div>
            </div>
            <div class="field">
                <label for="password_confirmation">Ripeti la nuova password</label>
                <input id="password_confirmation" v-model="form.password_confirmation" class="input" type="password" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="check" size="sm" /> Cambia password</button>
        </form>

        <div class="card pad">
            <div class="card-title"><Icon name="sparkle" size="sm" /> Scorciatoie</div>
            <dl class="meta-list">
                <dt><kbd>/</kbd></dt><dd style="text-align: left">cerca, da qualunque pagina</dd>
                <dt><kbd>Ctrl</kbd> <kbd>S</kbd></dt><dd style="text-align: left">salva una voce o un documento mentre lo scrivi</dd>
                <dt><kbd>Esc</kbd></dt><dd style="text-align: left">esce dalla ricerca</dd>
            </dl>
            <p class="hint" style="margin-top: 16px">Il tema chiaro o scuro si cambia con «Tema», in basso nella barra laterale.</p>
        </div>
    </div>
</template>
