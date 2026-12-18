<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import CopyButton from '../components/CopyButton.vue';
import { fullDate, shortDate } from '../lib/format.js';
import { t } from '../lib/i18n.js';

const props = defineProps({ url: String, token: String, existing: Object, tools: Object });
const user = computed(() => usePage().props.auth.user);
const demo = computed(() => usePage().props.demo);
const client = ref('cursor');

const key = computed(() => props.token ?? 'YOUR_KEY');
const server = computed(() => ({ url: props.url, headers: { Authorization: `Bearer ${key.value}` } }));
const cursorJson = computed(() => JSON.stringify({ mcpServers: { mizarel: server.value } }, null, 4));
const cursorBlock = computed(() => `"mizarel": ${JSON.stringify(server.value, null, 4)}`);
// The rule and the prompt below are read by the agents, not by people: they stay in English, whatever the interface language.
const cursorRule = "Use Mizarel, the shared memory of the development team (MCP server \"mizarel\"). At the start of every work conversation, before answering, call memory_context once, with the scope of the open project (if it is not clear, without a scope), and follow the instructions it contains. When you find out something your colleagues need too (a cause you found, a decision, a procedure, a pitfall), write it in Mizarel. Write entries in the language of the team's memory (memory_context says which one); talk to me in my language.";
const claudeCode = computed(() => `claude mcp add --transport http --scope user mizarel ${props.url} --header "Authorization: Bearer ${key.value}"`);
// Pasted once into the agent, after connecting: it brings into Mizarel what the person and their agent already know.
const importPrompt = `I want to bring into Mizarel, the shared memory of the development team, what I know and what my agent already knows. Mizarel is connected as an MCP server.

1. Call memory_context: read the Mizarel rules, the scopes and the index of the entries that are already there.

2. Gather what I have:
   - in the projects I work on: AGENTS.md, CLAUDE.md, the .cursor/rules folder, the technical notes in the repository;
   - if I use Claude Code: ~/.claude/CLAUDE.md and the memory folders of the projects;
   - my user rules and the Cursor Memories (Settings → Rules) you cannot read by yourself: ask me to paste them for you.

3. Keep only what my colleagues need:
   - how we work;
   - decisions made, with the reason why;
   - procedures, commands and configurations;
   - where things are;
   - problems already solved, and how.
   Leave out passwords, tokens, keys, customer data and personal things. Where there is a secret, write only where it is kept.

4. For each fact, first check with memory_search whether Mizarel already has it:
   - if it is there but you know something more, add it with memory_append;
   - if it is there and says something different, tell me without touching it;
   - if it is not there, it is a new entry.

5. Before writing, show me the list: address (scope/name), type, one-line description, and whether it is new or an addition. Wait for my OK.

6. Then write with memory_write:
   - one entry per fact;
   - scope "general" if it applies to all projects;
   - text written for a colleague who knows nothing of the context;
   - in the language of the team's memory (memory_context says which one), whatever language we are talking in;
   - absolute dates, not "yesterday" or "last week";
   - tickets as #1234.
   Mark as "always" only the rules everyone must know in every session.

7. Long things (specs, analyses, procedures many pages long) go in as a document with doc_write, not as an entry.

8. At the end, tell me what you created, what you added and what you left out, and why.`;
// A key expires after the days set by the installation (none: it never expires); 14 days before, the page says so.
const expiresIn = computed(() => props.existing?.expiresAt ? new Date(props.existing.expiresAt) - Date.now() : null);
const expired = computed(() => expiresIn.value !== null && expiresIn.value <= 0);
const expiresSoon = computed(() => expiresIn.value !== null && expiresIn.value > 0 && expiresIn.value < 14 * 86400000);
const connected = computed(() => !expired.value && props.existing?.lastUsedAt && Date.now() - new Date(props.existing.lastUsedAt) < 7 * 86400000);

function newKey() {
    if (props.existing && !confirm(t('Create a new key? The current one stops working and will have to be replaced in your agent.'))) return;
    router.post('/connect/key');
}

function revoke() {
    if (!confirm(t('Revoke the key? Your agent will not connect again until you create a new one.'))) return;
    router.delete('/connect/key');
}
</script>

<template>
    <Head :title="t('Connect your agent')" />

    <div class="head">
        <div>
            <h1>{{ t('Connect your agent') }}</h1>
            <p class="lead">{{ t('Mizarel connects to Cursor or Claude Code as an MCP server: at the start of every conversation the agent reads the memory, and while it works it writes down what your colleagues need too.') }}</p>
        </div>
    </div>

    <div class="steps">
        <section class="card step">
            <h3>{{ t('Your personal key') }}</h3>
            <template v-if="token">
                <div class="notice"><Icon name="alert" /><div>{{ t('Copy it now: you will not see it again. The instructions below already include it. If you lose it, create a new one and the old one stops working.') }}</div></div>
                <div class="snippet-box">
                    <div class="secret">{{ token }}</div>
                    <CopyButton :text="token" style="top: 10px" />
                </div>
            </template>
            <p v-else-if="demo">{{ t('In your own Mizarel you create your key here. The demo has none: agents cannot connect to it.') }}</p>
            <template v-else>
                <div v-if="expired || expiresSoon" class="notice"><Icon name="alert" /><div>{{ expired
                    ? t('Your key expired on :date: your agent cannot connect. Create a new one.', { date: shortDate(existing.expiresAt) })
                    : t('Your key expires on :date: create a new one before then.', { date: shortDate(existing.expiresAt) }) }}</div></div>
                <div class="status-line" style="margin-bottom: 14px">
                    <span :class="['pulse', { on: connected }]"></span>
                    <template v-if="existing">
                        {{ existing.lastUsedAt
                            ? t('Key created on :created, last used on :used.', { created: shortDate(existing.createdAt), used: fullDate(existing.lastUsedAt) })
                            : t('Key created on :created, not used yet.', { created: shortDate(existing.createdAt) }) }}
                        <template v-if="!expired && !expiresSoon">{{ existing.expiresAt ? t('It expires on :date.', { date: shortDate(existing.expiresAt) }) : t('It never expires.') }}</template>
                    </template>
                    <template v-else>{{ t("You don't have a key yet.") }}</template>
                </div>
                <div class="actions">
                    <button type="button" class="btn primary" @click="newKey"><Icon name="key" size="sm" /> {{ existing ? t('Create a new key') : t('Create the key') }}</button>
                    <button v-if="existing" type="button" class="btn danger" @click="revoke"><Icon name="x" size="sm" /> {{ t('Revoke') }}</button>
                </div>
            </template>
            <p class="hint" style="margin-top: 12px">{{ user?.canWrite
                ? t('The key acts as you: your agent can read and write. Do not put it in a repository and do not paste it in a chat.')
                : t('The key acts as you: your agent can only read. Do not put it in a repository and do not paste it in a chat.') }}</p>
        </section>

        <section class="card step">
            <h3>{{ t('Connect your agent') }}</h3>
            <div class="client-tabs">
                <button type="button" :class="['btn', 'sm', { primary: client === 'cursor' }]" @click="client = 'cursor'"><Icon name="cursor" size="sm" /> Cursor</button>
                <button type="button" :class="['btn', 'sm', { primary: client === 'claude' }]" @click="client = 'claude'"><Icon name="terminal" size="sm" /> Claude Code</button>
            </div>

            <div v-if="client === 'cursor'">
                <p style="margin-top: 14px">{{ t('Gear icon at the top right') }} → <strong>Open Customize</strong> → <strong>MCPs</strong> → <strong>New MCP Server</strong> → <strong>User</strong>. {{ t('This opens') }} <code>~/.cursor/mcp.json</code>: {{ t('if it is empty, paste all of this.') }}</p>
                <div class="snippet-box"><pre>{{ cursorJson }}</pre><CopyButton :text="cursorJson" /></div>
                <p>{{ t('If there are other servers already, add only this block inside') }} <code>mcpServers</code>, {{ t('separated from the others by a comma:') }}</p>
                <div class="snippet-box"><pre>{{ cursorBlock }}</pre><CopyButton :text="cursorBlock" /></div>
                <p>{{ t('Once the file is saved, in') }} <strong>MCPs</strong> {{ t('mizarel should have a green dot and “:all tools enabled” (:read if you can only read). Then', tools) }} <strong>Rules</strong> → <strong>User</strong> → <strong>+ New</strong>: {{ t('paste this rule and press Enter, so the agent reads Mizarel by itself.') }}</p>
                <div class="snippet-box"><pre>{{ cursorRule }}</pre><CopyButton :text="cursorRule" /></div>
                <p class="hint">{{ t('In versions of Cursor without “Customize” the same items are in Cursor Settings → MCP and Cursor Settings → Rules. The Claude Code extension inside Cursor does not read this file: connect it as Claude Code.') }}</p>
            </div>

            <div v-else>
                <p style="margin-top: 14px">{{ t('In the terminal:') }}</p>
                <div class="snippet-box"><pre>{{ claudeCode }}</pre><CopyButton :text="claudeCode" /></div>
                <p class="hint">{{ t('Claude Code gets the Mizarel instructions as soon as it connects: nothing else is needed. To check:') }} <code>claude mcp list</code>.</p>
            </div>
        </section>

        <section class="card step">
            <h3>{{ t('Try it') }}</h3>
            <p>{{ t('Open a new conversation and ask the agent') }} <em>{{ t('“What is in Mizarel?”') }}</em>. {{ t('It should call') }} <code>memory_context</code> {{ t('and answer with the scopes and the entries. Then, when it finds out something useful, ask it to write it in Mizarel: you will find it in') }} <Link href="/activity">{{ t('Activity') }}</Link> {{ t('with your name and the robot icon.') }}</p>
        </section>

        <section v-if="user?.canWrite" class="card step">
            <h3>{{ t('Bring into Mizarel what you already know') }}</h3>
            <p>{{ t('Just once, after connecting: paste this message into a new conversation with your agent. It gathers the rules and notes you and your agent already have, checks that Mizarel does not have them yet, and shows you the list before writing: nothing goes in that you have not approved.') }}</p>
            <div class="snippet-box"><pre class="wrap">{{ importPrompt }}</pre><CopyButton :text="importPrompt" /></div>
            <p class="hint">{{ t('Passwords, tokens and customer data stay out: in their place the agent only writes where they are kept.') }}</p>
        </section>
    </div>
</template>
