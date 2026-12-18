# Mizarel

La memoria condivisa di un team di sviluppo e dei suoi agenti AI. Dentro ci sono le regole di lavoro, le decisioni, lo stato dei lavori, i riferimenti e le istruzioni tecniche dei progetti, più i documenti (analisi, specifiche, passaggi di consegne, PDF e Word caricati).

Gli agenti di ognuno (Claude Code, Cursor o qualunque client MCP) si collegano come server MCP. All'inizio di una conversazione leggono la memoria, e mentre lavorano ci scrivono quello che serve anche ai colleghi. Le persone la consultano e la modificano dalle pagine web. La memoria sta sul server, non dentro uno strumento: chi cambia agente non perde niente.

## Come è fatta

- **Voci**: una per fatto, indicate come `ambito/nome` (per esempio `comune/rilasci`). Gli ambiti sono `comune` per quello che vale ovunque, poi uno per progetto o area di lavoro, con un livello di sottoambiti. Si gestiscono dalla pagina Ambiti.
- **Documenti**: testi in Markdown oppure file caricati. Dai PDF, dai .docx e dagli .odt si estrae il testo, così gli agenti lo possono leggere e cercare. I CSV si vedono come tabella, il codice colorato.
- **Versioni**: per modificare una voce o un documento serve la versione letta. Se nel frattempo un collega l'ha cambiata, la modifica viene rifiutata e non si sovrascrive niente. Ogni versione precedente resta nello storico, e le cose si archiviano invece di cancellarsi.
- **Ruoli**: *admin* fa tutto, compresi utenti e ambiti. *Scrittura* legge e scrive. *Lettura* legge soltanto, e il suo agente non vede nemmeno gli strumenti che scrivono.
- **Chiavi**: ognuno crea la sua dalla pagina «Collega il tuo agente», dove trova anche le istruzioni per Cursor e Claude Code. Una persona ha una sola chiave: se ne crea una nuova, quella vecchia smette di funzionare. Se un utente viene disattivato, anche le sue chiavi vengono revocate.
- **Documentazione dei repository**: se si vuole, ogni notte Mizarel legge Markdown, PDF e Word dai repository del team e li mette, in sola lettura, nell'ambito giusto (`config/mizarel.php`, `repository_docs`).

L'interfaccia offre anche: panoramica, ricerca full-text su voci e documenti (SQLite FTS5, accenti ignorati), attività di persone e agenti, indirizzi `ambito/nome` e ticket `#1234` che diventano link, «Cita» e «Citata da», confronto fra le versioni, «Da rivedere» (voci vecchie e possibili doppioni), mappa dei collegamenti, inviti con link al posto delle password, editor con anteprima, consumo stimato di token per persona, tema chiaro e scuro.

## Server MCP

`POST /mcp` con `Authorization: Bearer <chiave>`. Gli strumenti sono `memory_context`, `memory_search`, `memory_read`, `memory_write`, `memory_append`, `memory_archive`, `scope_save`, `doc_search`, `doc_read`, `doc_write` e `doc_archive`. Le istruzioni che arrivano al collegamento contengono già le voci «da sapere sempre» e l'indice, tenuti leggeri per non consumare troppi token.

## In locale

Servono PHP 8.3 o più recente (con `pdo_sqlite`), Composer e Node.

```sh
composer install
npm install && npm run build        # oppure npm run dev mentre si lavora all'interfaccia
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan mizarel:user nome@example.com "Nome Cognome" --role=admin   # stampa la password temporanea
php artisan serve --port=8090
php artisan test
```

Il database è SQLite (`database/database.sqlite`). I file dei documenti stanno in `storage/app/private/documents/`.

## Configurazione

Oltre alle variabili di Laravel, in `.env`:

| Variabile | A cosa serve |
|---|---|
| `MIZAREL_FILES_ROOT` | Dove stanno i file dei documenti (vuota: `storage/app/private`) |
| `MIZAREL_TICKET_URL` | Link dei ticket, con `{id}` al posto del numero (per esempio `https://redmine.example.com/issues/{id}`) |
| `MIZAREL_REPO_REMOTE`, `MIZAREL_REPO_FILE_URL` | Da dove si scaricano i repository e dove si vede un file sul web (vedi `config/mizarel.php`) |
| `STORAGE_KEY`, `STORAGE_SECRET`, `STORAGE_BUCKET`, `STORAGE_REGION`, `STORAGE_ENDPOINT`, `MIZAREL_BACKUP_PREFIX` | Backup notturno su uno storage compatibile S3 (AWS S3, Cloudflare R2, DigitalOcean Spaces e simili) |

## Sul server

L'installazione su un server Linux con nginx e PHP-FPM, gli aggiornamenti e il backup notturno sono spiegati in [deploy/README.md](deploy/README.md). Per caricare voci e documenti da un file c'è `php artisan mizarel:import`.

## Codice

- `app/Services/Memory/MemoryStore.php`: tutte le regole delle voci.
- `app/Services/Memory/MemoryContext.php`: il testo di avvio per gli agenti.
- `app/Services/Documents/`: i documenti, l'estrazione del testo e lo specchio dei repository.
- `app/Mcp/`: il server e gli strumenti MCP.
- `app/Http/Controllers/`: i controller, che passano i dati alle pagine con Inertia (`app/Support/Present.php` li prepara).
- `resources/js/`: l'interfaccia in Vue 3, con `pages/` (una per pagina), `components/` e `layouts/AppLayout.vue` (la barra laterale). Lo stile è in `resources/css/mizarel.css`.

## Licenza

Copyright (C) 2026 Davide Bortoloni.

Mizarel è software libero, distribuito con la licenza [GNU Affero General Public License, versione 3](LICENSE) (AGPL-3.0). Puoi usarlo, studiarlo, modificarlo e ridistribuirlo. Se lo modifichi e lo offri ad altri come servizio online, devi mettere a disposizione di quegli utenti il codice delle tue modifiche, con la stessa licenza.

Per usare Mizarel con condizioni diverse da quelle della AGPL è disponibile una licenza commerciale: scrivi all'autore.

Il nome «Mizarel» e il logo non sono coperti dalla licenza del codice: non si possono usare per prodotti o servizi derivati senza il permesso dell'autore.
