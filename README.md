<p align="center"><img src="brand/mizarel-simbolo.svg" width="120" alt="Mizarel"></p>

<h1 align="center">Mizarel</h1>

<p align="center">The memory and the work of your development team, shared with your AI agents.</p>

<p align="center">
  <a href="https://mizarel.com">mizarel.com</a> ·
  <a href="https://demo.mizarel.com">Demo</a> ·
  <a href="#run-it-with-docker">Docker</a> ·
  <a href="deploy/README.md">Install on a server</a> ·
  <a href="docs/connecting-agents.md">Connect your agent</a> ·
  <a href="LICENSE">AGPL-3.0</a>
</p>

---

Decisions, procedures, the pitfall someone already ran into: in Mizarel they are written once, and every agent of the team reads them at the start of every conversation. The projects are there too, with their tasks on a board that people and agents move together.

Everyone's agent (Claude Code, Cursor or any MCP client) connects to Mizarel as an MCP server with a personal key. At the start of a conversation it reads the rules and the index of what the team knows; while it works it writes down what colleagues will need too. Say «take the next task» and it gets the task, the notes of whoever worked on it before and the entries it needs. People do the same things from a web interface. Everything lives on your server, outside any single tool: whoever switches agent loses nothing.

![The board of a project](docs/screenshots/board.png)

## Why the name

Mizar, in the handle of the Big Dipper, looks like a single star to the naked eye. Through a telescope it splits in two, and astronomers later found that each of the two is a pair as well: with Alcor next to it, they count six stars held together. A team's memory works the same way: one thing from afar, the people of the team and their agents up close.

## What it does

- **Projects and tasks**: a project has a short key, and its tasks are `WEB-1`, `WEB-2`… in five columns, from the backlog to done. The place in the column is the priority, and every task has at most one person on it. People drag the cards; agents take the next task, and two asking at the same moment never get the same one.
- **Handovers**: a task keeps its whole story, with the notes of people and agents: what is done, what is left, where the code is. Whoever continues, or their agent, starts from there.
- **Entries**: one fact per entry, addressed as `scope/name` (for example `general/release-process`). Changing an entry needs the version you read: if a colleague changed it in the meantime the change is refused, so nothing is overwritten. Every previous version stays in the history, and things are archived, never deleted.
- **Scopes**: `general` for what is true everywhere, then one per project or area, with one level of sub-scopes. Whoever writes manages them, from the Scopes page or through their agent.
- **Documents**: Markdown texts or uploaded files. Text is extracted from PDF, .docx and .odt files so agents can read and search it; CSV files show as tables, code is highlighted.
- **Roles**: *admin* does everything, including people and settings. *Writer* reads and writes. *Reader* only reads, and their agent does not even see the tools that write.
- **Personal keys**: everyone creates their own key on the «Connect your agent» page, which has the steps for Claude Code and Cursor. A new key revokes the old one; deactivating a person revokes their keys.
- **Languages**: the interface speaks English, Italian, German, French and Spanish, and each person picks their own. The memory is written in one language chosen by an admin, so the search works for everyone; each agent reports what it reads in the language of its person.
- **Documentation from your repositories** (optional): every night Mizarel reads the Markdown, PDF and Word files of your repositories and keeps them, read-only, in the right scope, with a note on what each document is worth.

The interface also has: an overview with your open tasks, full-text search across tasks, entries and documents (SQLite FTS5, accents ignored), the activity of people and agents, `scope/name` addresses, `WEB-12` tasks and `#1234` tickets that become links, «Cites» and «Cited by», a diff between versions, «To review» (old entries and likely duplicates), a map of the links between entries, invitations by link instead of passwords, an editor with preview, the estimated token use per person, light and dark themes.

![An entry of the memory, with its history and the tasks that mention it](docs/screenshots/entry.png)

## The MCP server

`POST /mcp` with `Authorization: Bearer <key>`. The tools are `memory_context`, `memory_search`, `memory_read`, `memory_write`, `memory_append`, `memory_archive`, `scope_save`, `doc_search`, `doc_read`, `doc_write`, `doc_archive`, `project_save`, `task_list`, `task_read`, `task_take`, `task_save` and `task_note`. The instructions an agent receives when it connects already hold the «always know» entries, the index and the open tasks of its person, kept small to save tokens. Details in [docs/connecting-agents.md](docs/connecting-agents.md).

## Run it with Docker

```sh
git clone https://github.com/davidebortoloni/mizarel.git && cd mizarel
docker compose up -d
docker compose exec mizarel php artisan mizarel:user you@example.com "Your Name" --role=admin
```

The first start builds the image; `docker compose up -d` returns when Mizarel is ready. Open http://localhost:8080 and sign in with the temporary password the last command prints. Everything Mizarel keeps (the SQLite database, the uploaded files, the application key) is in the `mizarel-data` volume. Settings are environment variables at the top of `docker-compose.yml`, shared by both containers; behind HTTPS set `APP_URL` to the public address and `SESSION_SECURE_COOKIE` to `"true"`, and put the address of your reverse proxy in `TRUSTED_PROXIES` (comma separated, or `*` when only the proxy can reach the container), so that rate limits see the real address of each person.

To look around with the memory and the board of an imaginary team, on an empty installation: `docker compose exec mizarel php artisan mizarel:demo`.

To update: `git pull && docker compose up -d --build`. What changed in each version, and whether it needs anything by hand, is in the [releases](https://github.com/davidebortoloni/mizarel/releases): to hear about new ones, choose Watch → Custom → Releases on GitHub.

The containers run as the unprivileged user `mizarel` (uid 10001), and the server listens on port 8080 inside the container. A volume made by an older image, which ran as root, must be given to that user once (the container says so when it starts): `docker compose run --rm --user root --entrypoint chown mizarel -R 10001:10001 /data`.

## Install on a server

A classic installation with nginx, PHP-FPM and Let's Encrypt is described in [deploy/README.md](deploy/README.md).

## Run it locally (development)

You need PHP 8.3 or newer (with `pdo_sqlite`), Composer and Node 22.

```sh
composer install
npm install && npm run build        # or npm run dev while working on the interface
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan mizarel:user you@example.com "Your Name" --role=admin   # prints the temporary password
php artisan mizarel:demo                                           # optional: an example memory and project
php artisan serve --port=8090
php artisan test
```

The database is SQLite (`database/database.sqlite`). Uploaded files are in `storage/app/private/documents/`.

## Configuration

Besides Laravel's own variables, in `.env`:

| Variable | What it does |
|---|---|
| `MIZAREL_FILES_ROOT` | Where uploaded files are kept (empty: `storage/app/private`) |
| `MIZAREL_TICKET_URL` | Ticket links, with `{id}` in place of the number (for example `https://redmine.example.com/issues/{id}`) |
| `MIZAREL_REPO_REMOTE`, `MIZAREL_REPO_FILE_URL` | Where repositories are cloned from and where a file is shown on the web (see `config/mizarel.php`) |
| `MIZAREL_KEY_DAYS` | How many days a personal key for agents works after it is created (default 365; `0`: it never expires) |
| `MIZAREL_CSP_IMG_SRC` | Other sites the pictures in entries may come from, space separated (for example `https://wiki.example.com`). Empty: only pictures kept in Mizarel are shown |
| `MIZAREL_SOURCE_URL` | The link to the source code shown in the interface (point it to your fork if you change Mizarel) |
| `STORAGE_KEY`, `STORAGE_SECRET`, `STORAGE_BUCKET`, `STORAGE_REGION`, `STORAGE_ENDPOINT`, `MIZAREL_BACKUP_PREFIX` | Nightly backup to an S3-compatible storage (AWS S3, Cloudflare R2, DigitalOcean Spaces and the like) |
| `MIZAREL_BACKUP_PASSWORD` | Encrypts every file of the backup zip with AES-256 (recommended: the zip holds password hashes and sessions). Empty: the backup is not encrypted and the command warns about it |

The language of the memory is chosen by an admin on the People page.

## The code

- `app/Services/Memory/MemoryStore.php`: every rule of the entries.
- `app/Services/Memory/MemoryContext.php`: the text agents receive when they start.
- `app/Services/Tasks/`: every rule of projects and tasks.
- `app/Services/Documents/`: documents, text extraction and the mirror of the repositories.
- `app/Mcp/`: the MCP server and its tools.
- `app/Http/Controllers/`: the controllers, which hand the data to the pages through Inertia (`app/Support/Present.php` prepares it).
- `resources/js/`: the Vue 3 interface, with `pages/`, `components/` and `layouts/AppLayout.vue`. The style is in `resources/css/mizarel.css`.
- `lang/`: the translations of the interface, keyed by the English text (see [CONTRIBUTING.md](CONTRIBUTING.md)).

## Contributing

Bug reports, ideas and pull requests are welcome: read [CONTRIBUTING.md](CONTRIBUTING.md). Security problems go to [SECURITY.md](SECURITY.md), not to public issues.

## License

Copyright (C) 2026 Davide Bortoloni.

Mizarel is free software, released under the [GNU Affero General Public License, version 3](LICENSE) (AGPL-3.0). You may use it, study it, change it and share it. If you change it and offer it to others as an online service, you must let those users get the source code of your changes, under the same license.

If the AGPL does not fit your company, a commercial license is available: write to the author.

The name «Mizarel» and its logo are not covered by the license of the code: they may not be used for derived products or services without the author's permission.
