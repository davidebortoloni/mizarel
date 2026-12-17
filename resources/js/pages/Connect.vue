<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../components/Icon.vue';
import CopyButton from '../components/CopyButton.vue';
import { fullDate, shortDate } from '../lib/format.js';

const props = defineProps({ url: String, token: String, existing: Object });
const user = computed(() => usePage().props.auth.user);
const client = ref('cursor');

const key = computed(() => props.token ?? 'LA_TUA_CHIAVE');
const server = computed(() => ({ url: props.url, headers: { Authorization: `Bearer ${key.value}` } }));
const cursorJson = computed(() => JSON.stringify({ mcpServers: { mizarel: server.value } }, null, 4));
const cursorBlock = computed(() => `"mizarel": ${JSON.stringify(server.value, null, 4)}`);
const cursorRule = "Usa Mizarel, la memoria comune del team di sviluppo (server MCP «mizarel»). All'inizio di ogni conversazione di lavoro, prima di rispondere, chiama memory_context una volta sola, con l'ambito del progetto aperto (se non è chiaro, senza ambito) e segui le istruzioni che contiene. Quando scopri qualcosa che serve anche ai colleghi (una causa trovata, una decisione, una procedura, un trabocchetto) scrivilo in Mizarel.";
const claudeCode = computed(() => `claude mcp add --transport http --scope user mizarel ${props.url} --header "Authorization: Bearer ${key.value}"`);
// Pasted once into the agent, after connecting: it brings into Mizarel what the person and their agent already know.
const importPrompt = `Voglio portare in Mizarel, la memoria condivisa del team di sviluppo, quello che so e che il mio agente sa già. Mizarel è collegato come server MCP.

1. Chiama memory_context: leggi le regole di Mizarel, gli ambiti e l'indice delle voci che ci sono già.

2. Raccogli quello che c'è da me:
   - nei progetti su cui lavoro: AGENTS.md, CLAUDE.md, la cartella .cursor/rules, le note tecniche nel repository;
   - se uso Claude Code: ~/.claude/CLAUDE.md e le cartelle memory dei progetti;
   - le mie regole utente e le Memories di Cursor (Settings → Rules) non le puoi leggere da solo: chiedimi di incollartele.

3. Tieni solo quello che serve ai colleghi:
   - come si lavora;
   - decisioni prese, con il perché;
   - procedure, comandi e configurazioni;
   - dove si trovano le cose;
   - problemi già risolti e come.
   Lascia fuori password, token, chiavi, dati di clienti e cose personali. Dove c'è un segreto, scrivi solo dove si trova.

4. Per ogni fatto cerca prima con memory_search se Mizarel ce l'ha già:
   - se c'è, ma tu sai qualcosa in più, va aggiunto con memory_append;
   - se c'è e dice una cosa diversa, segnalamelo senza toccarlo;
   - se non c'è, è una voce nuova.

5. Prima di scrivere fammi vedere l'elenco: indirizzo (ambito/nome), tipo, descrizione di una riga, e se è nuova o un'aggiunta. Aspetta il mio ok.

6. Poi scrivi con memory_write:
   - una voce per fatto;
   - ambito «comune» se vale per tutti i progetti;
   - testo scritto per un collega che non sa niente del contesto;
   - date assolute, non «ieri» o «la settimana scorsa»;
   - i ticket come #1234.
   Segna «sempre» solo le regole che tutti devono sapere a ogni sessione.

7. Le cose lunghe (specifiche, analisi, procedure di molte pagine) vanno come documento con doc_write, non come voce.

8. Alla fine dimmi cosa hai creato, cosa hai aggiunto e cosa hai lasciato fuori, e perché.`;
const connected = computed(() => props.existing?.lastUsedAt && Date.now() - new Date(props.existing.lastUsedAt) < 7 * 86400000);

function newKey() {
    if (props.existing && !confirm('Creare una chiave nuova? Quella di adesso smette di funzionare e andrà sostituita nel tuo agente.')) return;
    router.post('/collega/chiave');
}

function revoke() {
    if (!confirm('Revocare la chiave? Il tuo agente non si collegherà più finché non ne crei una nuova.')) return;
    router.delete('/collega/chiave');
}
</script>

<template>
    <Head title="Collega il tuo agente" />

    <div class="head">
        <div>
            <h1>Collega il tuo agente</h1>
            <p class="lead">Mizarel si collega a Cursor o a Claude Code come server MCP: all'inizio di ogni conversazione l'agente legge la memoria, e mentre lavora ci scrive quello che serve anche ai colleghi.</p>
        </div>
    </div>

    <div class="steps">
        <section class="card step">
            <h3>La tua chiave personale</h3>
            <template v-if="token">
                <div class="notice"><Icon name="alert" /><div>Copiala adesso: non si vede più. Le istruzioni qui sotto ce l'hanno già dentro. Se la perdi, ne crei una nuova e quella vecchia smette di funzionare.</div></div>
                <div class="snippet-box">
                    <div class="secret">{{ token }}</div>
                    <CopyButton :text="token" style="top: 10px" />
                </div>
            </template>
            <template v-else>
                <div class="status-line" style="margin-bottom: 14px">
                    <span :class="['pulse', { on: connected }]"></span>
                    <template v-if="existing">
                        Chiave creata il {{ shortDate(existing.createdAt) }},
                        {{ existing.lastUsedAt ? `usata l'ultima volta il ${fullDate(existing.lastUsedAt)}` : 'non ancora usata' }}.
                    </template>
                    <template v-else>Non hai ancora una chiave.</template>
                </div>
                <div class="actions">
                    <button type="button" class="btn primary" @click="newKey"><Icon name="key" size="sm" /> {{ existing ? 'Crea una chiave nuova' : 'Crea la chiave' }}</button>
                    <button v-if="existing" type="button" class="btn danger" @click="revoke"><Icon name="x" size="sm" /> Revoca</button>
                </div>
            </template>
            <p class="hint" style="margin-top: 12px">La chiave vale come te: {{ user?.canWrite ? 'il tuo agente può leggere e scrivere' : 'il tuo agente può solo leggere' }}. Non metterla in un repository e non incollarla in chat.</p>
        </section>

        <section class="card step">
            <h3>Collega il tuo agente</h3>
            <div class="client-tabs">
                <button type="button" :class="['btn', 'sm', { primary: client === 'cursor' }]" @click="client = 'cursor'"><Icon name="cursor" size="sm" /> Cursor</button>
                <button type="button" :class="['btn', 'sm', { primary: client === 'claude' }]" @click="client = 'claude'"><Icon name="terminal" size="sm" /> Claude Code</button>
            </div>

            <div v-if="client === 'cursor'">
                <p style="margin-top: 14px">Rotellina in alto a destra → <strong>Open Customize</strong> → <strong>MCPs</strong> → <strong>New MCP Server</strong> → <strong>User</strong>. Si apre <code>~/.cursor/mcp.json</code>: se è vuoto incolla tutto questo.</p>
                <div class="snippet-box"><pre>{{ cursorJson }}</pre><CopyButton :text="cursorJson" /></div>
                <p>Se ci sono già altri server, aggiungi solo questo blocco dentro <code>mcpServers</code>, separato dagli altri da una virgola:</p>
                <div class="snippet-box"><pre>{{ cursorBlock }}</pre><CopyButton :text="cursorBlock" /></div>
                <p>Salvato il file, in <strong>MCPs</strong> mizarel deve avere il pallino verde e «11 tools enabled» (5 per chi ha solo la lettura). Poi <strong>Rules</strong> → <strong>User</strong> → <strong>+ New</strong>: incolla questa regola e premi Invio, così l'agente legge Mizarel da solo.</p>
                <div class="snippet-box"><pre>{{ cursorRule }}</pre><CopyButton :text="cursorRule" /></div>
                <p class="hint">Nelle versioni di Cursor senza «Customize» le stesse voci stanno in Cursor Settings → MCP e Cursor Settings → Rules. L'estensione Claude Code dentro Cursor non legge questo file: si collega come Claude Code.</p>
            </div>

            <div v-else>
                <p style="margin-top: 14px">Nel terminale:</p>
                <div class="snippet-box"><pre>{{ claudeCode }}</pre><CopyButton :text="claudeCode" /></div>
                <p class="hint">Claude Code riceve le istruzioni di Mizarel già al collegamento: non serve altro. Per controllare: <code>claude mcp list</code>.</p>
            </div>
        </section>

        <section class="card step">
            <h3>Prova</h3>
            <p>Apri una conversazione nuova e chiedi all'agente <em>«Cosa c'è in Mizarel?»</em>. Deve chiamare <code>memory_context</code> e risponderti con gli ambiti e le voci. Poi, quando scopre qualcosa di utile, chiedigli di scriverlo in Mizarel: lo trovi in <Link href="/attivita">Attività</Link> con il tuo nome e l'icona del robot.</p>
        </section>

        <section v-if="user?.canWrite" class="card step">
            <h3>Porta in Mizarel quello che sai già</h3>
            <p>Una volta sola, dopo esserti collegato: incolla questo messaggio in una conversazione nuova con il tuo agente. Raccoglie le regole e le note che avete già, tu e lui, controlla che Mizarel non le abbia già, e prima di scrivere ti fa vedere l'elenco: non entra niente che tu non abbia approvato.</p>
            <div class="snippet-box"><pre class="wrap">{{ importPrompt }}</pre><CopyButton :text="importPrompt" /></div>
            <p class="hint">Password, token e dati dei clienti restano fuori: al loro posto l'agente scrive solo dove si trovano.</p>
        </section>
    </div>
</template>
