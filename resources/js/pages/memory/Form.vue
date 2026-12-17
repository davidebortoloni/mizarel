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

const back = computed(() => (props.entry ? `/voci/${props.entry.scope}/${props.entry.name}` : '/voci'));

function save() {
    if (form.processing) return;
    if (props.entry) form.put(`/voci/${props.entry.scope}/${props.entry.name}`);
    else form.post('/voci');
}
</script>

<template>
    <Head :title="entry ? `Modifica ${entry.address}` : 'Nuova voce'" />

    <div class="crumbs">
        <Link href="/voci">Voci</Link><span class="sep">/</span>
        <template v-if="entry"><Link :href="back">{{ entry.address }}</Link><span class="sep">/</span><span>modifica</span></template>
        <span v-else>nuova</span>
    </div>

    <div class="head">
        <div>
            <h1>{{ entry ? 'Modifica la voce' : 'Nuova voce' }}</h1>
            <p class="lead">Una voce per fatto, scritta per i colleghi, con date assolute. Mai password, chiavi o token: si scrive dove si trovano, non il valore.</p>
        </div>
    </div>

    <form @submit.prevent="save">
        <div class="with-rail">
            <div>
                <div class="field">
                    <label for="description">Di cosa parla, in una riga</label>
                    <input id="description" v-model="form.description" class="input" type="text" required maxlength="300" placeholder="Per esempio: come si fa un rilascio">
                    <div class="hint">Finisce nell'indice che ogni agente riceve all'inizio: deve far capire quando leggere la voce.</div>
                </div>
                <MarkdownEditor v-model="form.body" hint="Markdown · gli indirizzi come comune/stile-codice diventano link · Ctrl+S salva" @save="save" />
            </div>

            <aside class="rail">
                <div class="card">
                    <div class="field">
                        <label for="scope">Ambito</label>
                        <select id="scope" v-model="form.scope" class="input">
                            <option v-for="item in scopes" :key="item.key" :value="item.key">{{ item.parent ? '↳ ' : '' }}{{ item.name }} · {{ item.key }}</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="name">Nome</label>
                        <input id="name" v-model="form.name" class="input mono" type="text" required pattern="[a-z0-9][a-z0-9\-]{0,79}" placeholder="come-si-rilascia">
                        <div class="hint">Minuscole, cifre e trattini.<template v-if="entry"> Cambiarlo, o cambiare l'ambito, sposta la voce.</template></div>
                    </div>
                    <div class="field">
                        <label for="type">Tipo</label>
                        <select id="type" v-model="form.type" class="input">
                            <option v-for="type in types" :key="type" :value="type">{{ TYPES[type]?.label ?? type }}</option>
                        </select>
                        <div class="hint">{{ TYPES[form.type]?.hint }}</div>
                    </div>
                    <div class="field">
                        <label class="check"><input v-model="form.always" type="checkbox"> <Icon name="star" size="sm" /> Da sapere sempre</label>
                        <div class="hint">Il testo intero arriva a ogni agente all'inizio. Solo per poche regole corte.</div>
                    </div>
                    <div class="field" style="margin-bottom: 0">
                        <label for="position">Ordine</label>
                        <input id="position" v-model="form.position" class="input" type="number" min="0" max="65535">
                    </div>
                </div>
                <div class="actions">
                    <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="check" size="sm" /> {{ form.processing ? 'Salvo…' : 'Salva' }}</button>
                    <Link class="btn ghost" :href="back">Annulla</Link>
                </div>
            </aside>
        </div>
    </form>
</template>
