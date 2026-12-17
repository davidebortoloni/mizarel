<script>
// The login page lives outside the app layout.
export default { layout: null };
</script>

<script setup>
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Logo from '../../components/Logo.vue';

const form = useForm({ email: '', password: '', remember: false });
const errors = computed(() => Object.values(usePage().props.errors ?? {}));
const login = () => form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Accedi" />

    <div class="login-wrap">
        <div class="login">
            <Logo class="logo-big" />
            <h1>Mizarel</h1>
            <p class="sub">La memoria condivisa del team di sviluppo</p>

            <div v-if="errors.length" class="errors"><Icon name="alert" /><div>{{ errors[0] }}</div></div>

            <form class="card" @submit.prevent="login">
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" v-model="form.email" class="input" type="email" required autofocus autocomplete="username" placeholder="nome.cognome@example.com">
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" v-model="form.password" class="input" type="password" required autocomplete="current-password">
                </div>
                <label class="check" style="margin-bottom: 16px"><input v-model="form.remember" type="checkbox"> Ricordami su questo computer</label>
                <button type="submit" class="btn primary" :disabled="form.processing">{{ form.processing ? 'Entro…' : 'Entra' }}</button>
            </form>
            <p class="hint" style="text-align: center; margin-top: 16px">Gli account li crea un admin di Mizarel.</p>
        </div>
    </div>
</template>
