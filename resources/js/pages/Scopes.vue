<script setup>
// The scopes: everyone sees them, whoever writes creates, describes, nests and removes them (to reorganize the entries).
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';

const props = defineProps({ scopes: Array });
const canWrite = computed(() => !!usePage().props.auth.user?.canWrite);

const FIELDS = ['name', 'description', 'position', 'parent'];
const rows = reactive({});
watch(() => props.scopes, (scopes) => {
    scopes.forEach((s) => (rows[s.id] = Object.fromEntries(FIELDS.map((k) => [k, s[k]]))));
}, { immediate: true });

// One level only: a parent is a top scope other than `comune`, and a scope with sub-scopes stays on top.
const parents = (scope) => props.scopes.filter((s) => !s.parent && s.key !== 'comune' && s.key !== scope?.key);
const canNest = (scope) => scope.key !== 'comune' && scope.children_count === 0;

const dirty = (scope) => FIELDS.some((k) => String(rows[scope.id][k] ?? '') !== String(scope[k] ?? ''));
const save = (scope) => router.put(`/ambiti/${scope.id}`, rows[scope.id], { preserveScroll: true });
const empty = (scope) => scope.entries_count + scope.documents_count === 0 && scope.children_count === 0;

function remove(scope) {
    if (!confirm(`Togliere l'ambito ${scope.key}? È vuoto: non si perde niente.`)) return;
    router.delete(`/ambiti/${scope.id}`, { preserveScroll: true });
}

const form = useForm({ key: '', name: '', description: '', position: 100, parent: '' });
const add = () => form.post('/ambiti', { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <Head title="Ambiti" />

    <div class="head">
        <div>
            <h1>Ambiti</h1>
            <p class="lead">
                Ogni voce e ogni documento sta in un ambito: <span class="addr">comune</span> per quello che vale ovunque, poi uno per progetto.
                Un ambito può stare sotto un altro (un livello solo): il padre tiene quello che vale per tutti i suoi sottoambiti, e la sua pagina mostra anche le loro voci.
                La chiave non si cambia, perché fa parte degli indirizzi: per rinominare un ambito si crea quello nuovo, ci si spostano le voci (dalla loro pagina o con l'agente) e si toglie quello vuoto.
            </p>
        </div>
    </div>

    <div class="card list">
        <div v-for="scope in scopes" :key="scope.id" class="item" :style="{ gridTemplateColumns: '170px minmax(0, 1fr) auto', alignItems: 'center', paddingLeft: scope.parent ? '40px' : undefined }">
            <div>
                <Link class="addr" style="color: var(--accent)" :href="`/voci?scope=${scope.key}`">{{ scope.parent ? '↳ ' : '' }}{{ scope.key }}/</Link>
                <div class="hint" style="margin-top: 2px">{{ scope.entries_count }} voci · {{ scope.documents_count }} documenti<template v-if="scope.children_count"> · {{ scope.children_count }} sottoambiti</template></div>
            </div>
            <div v-if="canWrite" style="display: grid; grid-template-columns: minmax(0, 1fr) 160px 80px; gap: 8px">
                <input v-model="rows[scope.id].name" class="input" type="text" required aria-label="Nome">
                <select v-model="rows[scope.id].parent" class="input" :disabled="!canNest(scope)" aria-label="Sotto l'ambito" :title="canNest(scope) ? 'Sotto quale ambito sta' : 'Ha dei sottoambiti, o è comune: resta in cima'">
                    <option value="">In cima</option>
                    <option v-for="p in parents(scope)" :key="p.key" :value="p.key">sotto {{ p.key }}</option>
                </select>
                <input v-model="rows[scope.id].position" class="input" type="number" min="0" title="Ordine" aria-label="Ordine">
                <input v-model="rows[scope.id].description" class="input" type="text" required style="grid-column: 1 / -1" aria-label="Descrizione">
            </div>
            <div v-else>
                <strong>{{ scope.name }}</strong>
                <div class="hint" style="margin-top: 2px">{{ scope.description }}</div>
            </div>
            <div v-if="canWrite" class="actions">
                <button type="button" :class="['btn', 'sm', { primary: dirty(scope) }]" :disabled="!dirty(scope)" @click="save(scope)">Salva</button>
                <button v-if="empty(scope) && scope.key !== 'comune'" type="button" class="btn sm ghost" title="L'ambito è vuoto" @click="remove(scope)"><Icon name="x" size="sm" /> Togli</button>
            </div>
        </div>
    </div>

    <template v-if="canWrite">
        <h2 class="section"><Icon name="plus" size="sm" /> Nuovo ambito</h2>
        <form class="card pad" @submit.prevent="add">
            <div class="grid-3">
                <div class="field"><label for="key">Chiave</label><input id="key" v-model="form.key" class="input mono" type="text" required pattern="[a-z0-9][a-z0-9\-]*" placeholder="per esempio backend"></div>
                <div class="field"><label for="name">Nome</label><input id="name" v-model="form.name" class="input" type="text" required></div>
                <div class="field">
                    <label for="parent">Sotto l'ambito</label>
                    <select id="parent" v-model="form.parent" class="input">
                        <option value="">Nessuno, in cima</option>
                        <option v-for="p in parents(null)" :key="p.key" :value="p.key">{{ p.key }}</option>
                    </select>
                </div>
            </div>
            <div class="grid-3">
                <div class="field" style="grid-column: span 2"><label for="description">Descrizione</label><input id="description" v-model="form.description" class="input" type="text" required></div>
                <div class="field"><label for="position">Ordine</label><input id="position" v-model="form.position" class="input" type="number" min="0"></div>
            </div>
            <button type="submit" class="btn primary" :disabled="form.processing"><Icon name="plus" size="sm" /> Crea l'ambito</button>
        </form>
    </template>
</template>
