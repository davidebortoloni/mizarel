<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import Author from '../components/Author.vue';
import { EVENTS, eventPhrase, dayKey, dayLabel, fullDate, number, plural, time } from '../lib/format.js';
import { t } from '../lib/i18n.js';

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

const lastWeek = computed(() => {
    const s = props.summary;
    const replace = {
        changes: plural(s.changes, t('change'), t('changes')),
        people: plural(s.people, t('person'), t('people')),
        agents: number(s.by_agents),
    };
    return s.by_agents
        ? t('In the last 7 days: :changes by :people, :agents of them by agents.', replace)
        : t('In the last 7 days: :changes by :people.', replace);
});

// The sentence around the number of tokens, which is in bold.
const usageText = computed(() => {
    if (!props.usage?.calls) return ['', ''];
    return t('About :tokens of text given to the agents in :calls.', { calls: plural(props.usage.calls, t('call'), t('calls')) }).split(':tokens');
});
</script>

<template>
    <Head :title="t('Activity')" />

    <div class="head">
        <div>
            <h1>{{ t('Activity') }}</h1>
            <p class="lead">
                {{ t('Who wrote what, people and agents.') }} {{ lastWeek }}
            </p>
        </div>
    </div>

    <section v-if="usage?.calls" class="card pad usage">
        <div class="card-title"><Icon name="bot" size="sm" /> {{ t('Mizarel and the agents, last :days days', { days: usage.days }) }}</div>
        <p class="hint" style="margin-top: 0">
            {{ usageText[0] }}<b>{{ plural(usage.tokens, t('token'), t('tokens')) }}</b>{{ usageText[1] }}
            {{ t('Each text then stays in the conversation and is sent again at every step: the real cost is higher, but this is the number to keep low.') }}
        </p>
        <table class="usage-table">
            <thead>
                <tr><th>{{ t('Person') }}</th><th class="num">{{ t('Calls') }}</th><th class="num">{{ t('Estimated tokens') }}</th><th>{{ t('Heaviest') }}</th></tr>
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
                            <span v-if="event.archived" class="chip archived">{{ t('now in the archive') }}</span>
                        </div>
                    </div>
                    <time :title="fullDate(event.at)">{{ time(event.at) }}</time>
                </li>
            </ul>
        </div>
    </template>

    <div v-if="!events.length" class="card empty"><Icon name="activity" /><div>{{ t('No activity yet.') }}</div></div>
</template>
