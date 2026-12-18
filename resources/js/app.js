// Mizarel's frontend: Vue 3 pages served by Laravel through Inertia.
// Navigation never reloads the page; the server still decides what every page shows.
import '../css/mizarel.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import AppLayout from './layouts/AppLayout.vue';
import { i18n } from './lib/i18n.js';

const pages = import.meta.glob('./pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} · Mizarel` : 'Mizarel'),
    resolve: async (name) => {
        const page = await pages[`./pages/${name}.vue`]();
        // Every page lives inside the app layout (sidebar and all), unless it says otherwise (login).
        page.default.layout = page.default.layout === undefined ? AppLayout : page.default.layout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).use(i18n).mount(el);
    },
    progress: { color: '#a594ff', delay: 120 },
});
