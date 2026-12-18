<script setup>
// A task in a list (the home page, the search).
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import Ago from './Ago.vue';
import { STATUSES } from '../lib/format.js';

// mine: in a list of one's own tasks the name says nothing.
defineProps({ task: { type: Object, required: true }, mine: { type: Boolean, default: false } });
</script>

<template>
    <Link class="item" :href="`/tasks/${task.address}`">
        <div class="t">{{ task.title }}</div>
        <div class="s">
            <span class="addr"><b>{{ task.address }}</b></span>
            <span :class="['status', task.status]">{{ STATUSES[task.status] }}</span>
            <span>{{ task.projectName }}</span>
            <span v-if="task.notes" class="notes" :title="t('Notes')"><Icon name="note" size="sm" /> {{ task.notes }}</span>
        </div>
        <!-- The passage comes from the server already escaped, with <mark> around the match. -->
        <div v-if="task.snippet" class="snippet" v-html="task.snippet"></div>
        <div class="r"><Ago :at="task.updatedAt" /><template v-if="!mine && task.assignee"><br>{{ task.assignee.name }}</template></div>
    </Link>
</template>
