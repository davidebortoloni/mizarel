<script>
// The invitation page lives outside the app layout, like the login.
export default { layout: null };
</script>

<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../components/Icon.vue';
import Logo from '../../components/Logo.vue';

const props = defineProps({ token: String, person: Object });
const errors = computed(() => Object.values(usePage().props.errors ?? {}));
const form = useForm({ password: '', password_confirmation: '' });
const accept = () => form.post(`/invito/${props.token}`, { onFinish: () => form.reset() });
</script>

<template>
    <Head title="Invito" />

    <div class="login-wrap">
        <div class="login">
            <Logo class="logo-big" />
            <h1>Mizarel</h1>
            <p class="sub">La memoria condivisa del team di sviluppo</p>

            <div v-if="errors.length" class="errors"><Icon name="alert" /><div>{{ errors[0] }}</div></div>

            <template v-if="person">
                <form class="card" @submit.prevent="accept">
                    <p style="margin: 0 0 16px">Ciao <strong>{{ person.name }}</strong>, scegli la tua password e sei dentro. Per entrare userai <strong>{{ person.email }}</strong>.</p>
                    <div class="field">
                        <label for="password">Password</label>
                        <input id="password" v-model="form.password" class="input" type="password" required minlength="10" autocomplete="new-password" autofocus>
                        <div class="hint">Almeno 10 caratteri.</div>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Ripetila</label>
                        <input id="password_confirmation" v-model="form.password_confirmation" class="input" type="password" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn primary" :disabled="form.processing">{{ form.processing ? 'Un attimo…' : 'Entra in Mizarel' }}</button>
                </form>
            </template>
            <div v-else class="card" style="text-align: center">
                <p style="margin: 0 0 14px">Questo invito non è valido o è scaduto. Chiedine uno nuovo a un admin di Mizarel.</p>
                <Link class="btn" href="/login">Vai all'accesso</Link>
            </div>
        </div>
    </div>
</template>
