<script setup>
// The frame of every page: the sidebar stays put while the pages change.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Logo from '../components/Logo.vue';
import { ROLES, initials } from '../lib/format.js';
import { familyOf } from '../lib/scopes.js';

const page = usePage();
const user = computed(() => page.props.auth.user);
const scopes = computed(() => page.props.navScopes ?? []);
const flash = computed(() => page.props.flash?.status);
const errors = computed(() => Object.values(page.props.errors ?? {}));
const component = computed(() => page.component);
const menuOpen = ref(false);
const search = ref('');
const searchInput = ref(null);

// Which scope the page is about: the filter of a list, or the scope of an entry or document.
const currentScope = computed(() => {
    const props = page.props;
    return props.filters?.scope || props.entry?.scope || props.document?.scope || null;
});

// The top scopes, and the sub-scopes only of the family being looked at: the sidebar stays short.
const navScopes = computed(() => {
    const family = familyOf(scopes.value, currentScope.value);
    return scopes.value.filter((s) => !s.parent || s.parent === family);
});

const is = (...names) => names.some((name) => component.value === name || component.value.startsWith(`${name}/`));

function submitSearch() {
    const q = search.value.trim();
    router.get('/cerca', q ? { q } : {});
}

function toggleTheme() {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    localStorage.setItem('mizarel-theme', next);
}

function logout() {
    router.post('/logout');
}

// «/» focuses the search from anywhere, Esc leaves it.
function keydown(event) {
    const el = document.activeElement;
    const typing = el && (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable);
    if (event.key === '/' && !typing) {
        event.preventDefault();
        searchInput.value?.focus();
        searchInput.value?.select();
    }
    if (event.key === 'Escape' && el === searchInput.value) el.blur();
}

onMounted(() => document.addEventListener('keydown', keydown));
onBeforeUnmount(() => document.removeEventListener('keydown', keydown));

// Keep the sidebar search in step with the search page; close the mobile menu after every visit.
watch(() => page.url, () => {
    menuOpen.value = false;
    search.value = component.value === 'Search' ? page.props.q ?? '' : '';
}, { immediate: true });
</script>

<template>
    <div :class="['app', { 'menu-open': menuOpen }]">
        <aside class="sidebar">
            <Link class="brand" href="/">
                <Logo />
                <span>Mizarel<small>la memoria dello sviluppo</small></span>
            </Link>

            <form class="side-search" role="search" @submit.prevent="submitSearch">
                <Icon name="search" size="sm" />
                <input ref="searchInput" v-model="search" type="search" placeholder="Cerca" aria-label="Cerca in Mizarel">
                <kbd>/</kbd>
            </form>

            <nav class="nav">
                <Link href="/" :class="{ on: is('Home') }"><Icon name="home" /> Panoramica</Link>
                <Link href="/voci" :class="{ on: is('memory') && !currentScope }"><Icon name="book" /> Voci</Link>
                <Link href="/documenti" :class="{ on: is('documents') && !currentScope }"><Icon name="file" /> Documenti</Link>
                <Link href="/attivita" :class="{ on: is('Activity') }"><Icon name="activity" /> Attività</Link>
                <Link href="/mappa" :class="{ on: is('Map') }"><Icon name="map" /> Mappa</Link>
                <Link href="/da-rivedere" :class="{ on: is('Review') }"><Icon name="clock" /> Da rivedere <span v-if="page.props.reviewCount" class="count badge">{{ page.props.reviewCount }}</span></Link>
            </nav>

            <div class="side-label">Ambiti</div>
            <nav class="nav">
                <Link v-for="scope in navScopes" :key="scope.key" :href="`/voci?scope=${scope.key}`" :class="{ on: currentScope === scope.key, sub: scope.parent }" :title="scope.description">
                    <span class="scope-dot"></span> {{ scope.name }} <span class="count">{{ scope.entries + scope.documents }}</span>
                </Link>
            </nav>

            <div class="side-bottom">
                <nav class="nav">
                    <Link href="/collega" :class="{ on: is('Connect') }"><Icon name="plug" /> Collega il tuo agente</Link>
                    <Link href="/ambiti" :class="{ on: is('Scopes') }"><Icon name="layers" /> Ambiti</Link>
                    <Link v-if="user?.isAdmin" href="/admin/utenti" :class="{ on: is('admin/Users') }"><Icon name="users" /> Persone</Link>
                </nav>
                <Link class="me" href="/account" title="Il mio account">
                    <span class="avatar">{{ initials(user?.name) }}</span>
                    <span class="who">
                        <strong>{{ user?.name }}</strong>
                        <span>{{ ROLES[user?.role] ?? user?.role }}</span>
                    </span>
                </Link>
                <div class="me-tools">
                    <button type="button" class="btn sm ghost" aria-label="Tema chiaro o scuro" @click="toggleTheme"><Icon name="sun" size="sm" /> Tema</button>
                    <button type="button" class="btn sm ghost" @click="logout"><Icon name="logout" size="sm" /> Esci</button>
                </div>
            </div>
        </aside>

        <div class="main" @click="menuOpen = false">
            <div class="topbar">
                <button type="button" class="icon-btn" aria-label="Menu" @click.stop="menuOpen = !menuOpen"><Icon name="menu" /></button>
                <Link class="brand" href="/"><Logo /> Mizarel</Link>
            </div>
            <div class="page">
                <div v-if="flash" class="flash"><Icon name="check" /><div>{{ flash }}</div></div>
                <div v-if="errors.length" class="errors">
                    <Icon name="alert" />
                    <div v-if="errors.length === 1">{{ errors[0] }}</div>
                    <ul v-else><li v-for="(error, i) in errors" :key="i">{{ error }}</li></ul>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
