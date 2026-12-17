<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Author from '../components/Author.vue';
import { EVENTS, eventPhrase, dayKey, dayLabel, fullDate, number, time } from '../lib/format.js';

const props = defineProps({ events: Array, summary: Object, usage: Object });

const days = computed(() => {
    const groups = [];
    for (const event of props.events) {
        const key = dayKey(new Date(event.at));
        const last = groups[groups.length - 1];
        if (last && last.key === key) last.items.push(event);
        else groups.push({ key, label: dayLabel(event.at), items: [event] });
    }
    return groups;
});
</script>

<template>
    <Head title="Attività" />

    <div class="head">
        <div>
            <h1>Attività</h1>
            <p class="lead">
                Chi ha scritto cosa, persone e agenti. Negli ultimi 7 giorni: {{ summary.changes }} {{ summary.changes === 1 ? 'modifica' : 'modifiche' }}
                da {{ summary.people }} {{ summary.people === 1 ? 'persona' : 'persone' }}<template v-if="summary.by_agents">, {{ summary.by_agents }} fatte dagli agenti</template>.
            </p>
        </div>
    </div>

    <section v-if="usage?.calls" class="card pad usage">
        <div class="card-title"><Icon name="bot" size="sm" /> Mizarel e gli agenti, ultimi {{ usage.days }} giorni</div>
        <p class="hint" style="margin-top: 0">
            Circa <b>{{ number(usage.tokens) }} token</b> di testo dati agli agenti in {{ number(usage.calls) }} chiamate.
            Ogni testo resta poi nella conversazione e viene rimandato a ogni passo: il costo vero è più alto, ma è questo il numero da tenere basso.
        </p>
        <table class="usage-table">
            <thead>
                <tr><th>Persona</th><th class="num">Chiamate</th><th class="num">Token stimati</th><th>Pesa di più</th></tr>
            </thead>
            <tbody>
                <tr v-for="person in usage.people" :key="person.name">
                    <td>{{ person.name }}</td>
                    <td class="num">{{ number(person.calls) }}</td>
                    <td class="num">{{ number(person.tokens) }}</td>
                    <td><code>{{ person.top }}</code></td>
                </tr>
            </tbody>
        </table>
    </section>

    <template v-for="day in days" :key="day.key">
        <h2 class="section"><Icon name="clock" size="sm" /> {{ day.label }}</h2>
        <div class="card">
            <ul class="feed">
                <li v-for="(event, i) in day.items" :key="i">
                    <span :class="['ev', event.event]"><Icon :name="EVENTS[event.event]?.icon ?? 'edit'" size="sm" /></span>
                    <div class="line">
                        <Link class="title" :href="event.url">{{ event.title }}</Link>
                        <div class="sub">
                            <span class="addr">{{ event.address }}</span>
                            <span><Author :author="event.author" /> {{ eventPhrase(event.event, event.kind) }}</span>
                            <span v-if="event.archived" class="chip archived">ora archiviat{{ event.kind === 'entry' ? 'a' : 'o' }}</span>
                        </div>
                    </div>
                    <time :title="fullDate(event.at)">{{ time(event.at) }}</time>
                </li>
            </ul>
        </div>
    </template>

    <div v-if="!events.length" class="card empty"><Icon name="activity" /><div>Ancora nessuna attività.</div></div>
</template>
