<script setup>
// The map of Mizarel: entries and documents as nodes, a line every time one cites another.
// Layout by d3-force, drawn in SVG; drag a node, drag the background to move, wheel to zoom.
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { forceCenter, forceCollide, forceLink, forceManyBody, forceSimulation, forceX, forceY } from 'd3-force';
import Icon from '../components/Icon.vue';
import { TYPES, plural } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const props = defineProps({ nodes: Array, links: Array });
const scopes = computed(() => usePage().props.navScopes ?? []);

const PALETTE = ['#a594ff', '#7d9bff', '#f5b544', '#c58cff', '#f47cb6', '#6ee7a1', '#ff8f6b', '#5ec8f2', '#e4e46b'];
const color = (scope) => PALETTE[Math.max(0, scopes.value.findIndex((s) => s.key === scope)) % PALETTE.length];

const hidden = ref(new Set());
const query = ref('');
const hover = ref(null);
const tick = ref(0);
const view = ref({ x: 0, y: 0, k: 1 });
const svg = ref(null);
const size = ref({ w: 800, h: 600 });

// Working copies: d3 writes x, y, vx, vy on them.
const graph = shallowRef({ nodes: [], links: [] });
let simulation = null;

const degree = computed(() => {
    const count = {};
    props.links.forEach((l) => {
        count[l.source] = (count[l.source] ?? 0) + 1;
        count[l.target] = (count[l.target] ?? 0) + 1;
    });
    return count;
});
const radius = (n) => 5 + 2.2 * Math.sqrt(degree.value[n.id] ?? 0);

const neighbours = computed(() => {
    if (!hover.value) return null;
    const set = new Set([hover.value.id]);
    graph.value.links.forEach((l) => {
        if (l.source.id === hover.value.id) set.add(l.target.id);
        if (l.target.id === hover.value.id) set.add(l.source.id);
    });
    return set;
});

const matches = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return null;
    return new Set(graph.value.nodes.filter((n) => n.id.includes(q) || n.title.toLowerCase().includes(q)).map((n) => n.id));
});

function build() {
    const visible = props.nodes.filter((n) => !hidden.value.has(n.scope)).map((n) => ({ ...n }));
    const ids = new Set(visible.map((n) => n.id));
    const links = props.links.filter((l) => ids.has(l.source) && ids.has(l.target)).map((l) => ({ ...l }));

    // Each scope pulls its nodes toward its own point on a circle, so the projects show up as islands.
    const keys = scopes.value.map((s) => s.key);
    const anchor = (scope) => {
        const angle = (Math.max(0, keys.indexOf(scope)) / Math.max(1, keys.length)) * Math.PI * 2;
        return { x: Math.cos(angle) * 260, y: Math.sin(angle) * 200 };
    };

    simulation?.stop();
    simulation = forceSimulation(visible)
        .force('link', forceLink(links).id((d) => d.id).distance(70).strength(0.35))
        .force('charge', forceManyBody().strength(-140))
        .force('center', forceCenter(0, 0))
        .force('x', forceX((d) => anchor(d.scope).x).strength(0.06))
        .force('y', forceY((d) => anchor(d.scope).y).strength(0.06))
        .force('collide', forceCollide((d) => radius(d) + 6))
        .on('tick', () => tick.value++);

    graph.value = { nodes: visible, links };
}

function toggleScope(key) {
    const next = new Set(hidden.value);
    next.has(key) ? next.delete(key) : next.add(key);
    hidden.value = next;
    build();
}

// ---------- pan, zoom, drag ----------
let pan = null;
let dragged = null;
let moved = false;

function toGraph(event) {
    const rect = svg.value.getBoundingClientRect();
    return {
        x: (event.clientX - rect.left - rect.width / 2 - view.value.x) / view.value.k,
        y: (event.clientY - rect.top - rect.height / 2 - view.value.y) / view.value.k,
    };
}

function down(event, node = null) {
    moved = false;
    event.target.setPointerCapture?.(event.pointerId);
    if (node) {
        dragged = node;
        node.fx = node.x;
        node.fy = node.y;
        simulation.alphaTarget(0.25).restart();
    } else {
        pan = { x: event.clientX - view.value.x, y: event.clientY - view.value.y };
    }
}

function move(event) {
    if (dragged) {
        const p = toGraph(event);
        dragged.fx = p.x;
        dragged.fy = p.y;
        moved = true;
    } else if (pan) {
        view.value = { ...view.value, x: event.clientX - pan.x, y: event.clientY - pan.y };
        moved = true;
    }
}

function up() {
    if (dragged) {
        dragged.fx = null;
        dragged.fy = null;
        simulation.alphaTarget(0);
    }
    dragged = null;
    pan = null;
}

function open(node) {
    if (!moved) router.visit(node.url);
}

function wheel(event) {
    event.preventDefault();
    const rect = svg.value.getBoundingClientRect();
    const mx = event.clientX - rect.left - rect.width / 2;
    const my = event.clientY - rect.top - rect.height / 2;
    const k = Math.min(4, Math.max(0.25, view.value.k * (event.deltaY < 0 ? 1.12 : 1 / 1.12)));
    const ratio = k / view.value.k;
    view.value = { k, x: mx - (mx - view.value.x) * ratio, y: my - (my - view.value.y) * ratio };
}

const reset = () => (view.value = { x: 0, y: 0, k: 1 });

function resize() {
    if (svg.value) size.value = { w: svg.value.clientWidth, h: svg.value.clientHeight };
}

onMounted(() => {
    resize();
    window.addEventListener('resize', resize);
    build();
});
onBeforeUnmount(() => {
    simulation?.stop();
    window.removeEventListener('resize', resize);
});

const dim = (node) => (neighbours.value && !neighbours.value.has(node.id)) || (matches.value && !matches.value.has(node.id));
// Labels only where they help: the node under the mouse and its neighbours, search matches,
// the real hubs, and everything once zoomed in enough for them not to overlap.
const showLabel = (node) => hover.value?.id === node.id || neighbours.value?.has(node.id) || matches.value?.has(node.id) || (degree.value[node.id] ?? 0) >= 8 || view.value.k > 1.8;
const shortName = (id) => id.split('/')[1];
</script>

<template>
    <Head :title="t('Map')" />

    <div class="head">
        <div>
            <h1>{{ t('Map') }}</h1>
            <p class="lead">{{ t('Every dot is an entry, every square a document; the lines are citations. The most connected ones are bigger. Hover over a dot to see its neighbours, click it to open it; drag to move around, scroll to zoom.') }}</p>
        </div>
    </div>

    <div class="map-tools">
        <div class="grow filters" style="margin: 0">
            <div class="grow">
                <Icon name="search" size="sm" />
                <input v-model="query" class="input" type="search" :placeholder="t('Highlight by name or description')">
            </div>
        </div>
        <button v-for="scope in scopes" :key="scope.key" type="button" :class="['scope-toggle', { off: hidden.has(scope.key) }]" @click="toggleScope(scope.key)">
            <span class="dot" :style="{ background: color(scope.key) }"></span> {{ scope.name }}
        </button>
        <button type="button" class="btn sm ghost" @click="reset">{{ t('Recenter') }}</button>
    </div>

    <div class="card map-wrap">
        <svg ref="svg" class="map" @pointerdown.self="down($event)" @pointermove="move" @pointerup="up" @pointerleave="up" @wheel="wheel">
            <g :transform="`translate(${size.w / 2 + view.x}, ${size.h / 2 + view.y}) scale(${view.k})`" :data-tick="tick">
                <line v-for="(link, i) in graph.links" :key="i" :x1="link.source.x" :y1="link.source.y" :x2="link.target.x" :y2="link.target.y"
                      :class="['edge', { lit: hover && (link.source.id === hover.id || link.target.id === hover.id), faded: neighbours && !(link.source.id === hover.id || link.target.id === hover.id) }]" />
                <g v-for="node in graph.nodes" :key="node.id" :transform="`translate(${node.x ?? 0}, ${node.y ?? 0})`" :class="['node', { faded: dim(node) }]"
                   @pointerdown.stop="down($event, node)" @pointerenter="hover = node" @pointerleave="hover = null" @click="open(node)">
                    <circle v-if="node.always" :r="radius(node) + 4" class="halo" :style="{ stroke: color(node.scope) }" />
                    <circle v-if="node.kind === 'entry'" :r="radius(node)" :style="{ fill: color(node.scope) }" />
                    <rect v-else :x="-radius(node)" :y="-radius(node)" :width="radius(node) * 2" :height="radius(node) * 2" rx="2" :style="{ fill: color(node.scope) }" />
                    <text v-if="showLabel(node)" :y="radius(node) + 12" text-anchor="middle">{{ shortName(node.id) }}</text>
                </g>
            </g>
        </svg>

        <div v-if="hover" class="map-tip">
            <div class="addr">{{ hover.id }}</div>
            <div class="t">{{ hover.title }}</div>
            <div class="hint" style="margin: 2px 0 0">
                {{ hover.kind === 'entry' ? (TYPES[hover.type]?.label ?? t('entry')) : t('document') }} · {{ plural(degree[hover.id] ?? 0, t('link'), t('links')) }}
            </div>
        </div>
        <div v-if="!graph.nodes.length" class="empty" style="position: absolute; inset: 0; display: grid; place-items: center">{{ t('No scope selected.') }}</div>
    </div>
</template>
