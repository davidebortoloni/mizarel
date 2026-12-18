# Connecting your agent

Mizarel is an MCP server at `https://<your-mizarel>/mcp`. Every person creates their own key on the **Connect your agent** page of the interface: the page shows the exact commands with your address and key filled in. This document explains the same steps for whoever wants to read them first.

A key acts as you: the agent can read and write what you can. Do not put it in a repository or paste it in a chat. Creating a new key revokes the old one.

## Claude Code

```sh
claude mcp add --transport http --scope user mizarel https://<your-mizarel>/mcp --header "Authorization: Bearer <your-key>"
```

Claude Code reads the instructions the server sends when it connects, which already contain the «always know» entries and the index.

## Cursor

Open **Cursor Settings → MCP → New MCP Server** (it opens `~/.cursor/mcp.json`) and add:

```json
{
    "mcpServers": {
        "mizarel": {
            "url": "https://<your-mizarel>/mcp",
            "headers": { "Authorization": "Bearer <your-key>" }
        }
    }
}
```

Cursor does not always use the instructions of the server, so also add a **User Rule** (Cursor Settings → Rules) like the one the Connect page suggests: call `memory_context` once at the start of every work conversation, with the scope of the project, and write down what colleagues will need.

## Other MCP clients

Any client that speaks MCP over HTTP works: the address is `/mcp` and the key goes in the `Authorization: Bearer` header. Without a key the server answers 401.

## The tools

| Tool | What it does |
|---|---|
| `memory_context` | The starting point: how the memory works, the «always know» entries and the index (of a scope, if given) |
| `memory_search` | Searches the entries (address, description, text) |
| `memory_read` | Reads one entry with its version (needed to change it), optionally its history |
| `memory_write` | Creates an entry or replaces it whole (with the version read) |
| `memory_append` | Adds a paragraph at the end of an entry, no version needed |
| `memory_archive` | Archives (or restores) an outdated entry |
| `scope_save` | Creates, renames, moves or removes an empty scope |
| `doc_search` | Searches the documents, including the text extracted from files |
| `doc_read` | Reads a document, in parts if it is long |
| `doc_write` | Creates a Markdown document or writes a new version |
| `doc_archive` | Archives (or restores) a document |
| `task_list` | The projects and their tasks, as on the board; by person, status or text |
| `task_read` | Reads a task: description, notes, version, the entries it mentions, optionally its history |
| `task_take` | Takes a task, or the next one: assigns it to you, moves it to `doing`, gives the agent what it needs to start |
| `task_save` | Creates a task, or changes, moves, assigns, reorders or archives one |
| `task_note` | Adds a note to a task, for whoever continues |
| `project_save` | Creates, changes or archives a project |

A reader's agent only sees the tools that read.

## Working on tasks

A project has a short key (`WEB`) and points to the scope whose memory it uses; its tasks are `WEB-1`, `WEB-2`… in five columns: `backlog`, `todo`, `doing`, `review`, `done`. The order in a column is the priority. Talk to your agent as you would to a colleague:

- «Create the project APP for the mobile app and put these three things in todo.»
- «Take the next task.» It gets the first one in `todo` assigned to you, or the first free one. Two agents asking at the same moment never get the same task.
- «Stop here and leave it to Anna.» It writes a note with what is done and what is left, and assigns the task.

A task that someone else has is not taken away: it has to be assigned again first. The agent sees your open tasks at the start of every conversation.

If your agent already has a skill or another tool for «tasks» (Jira, Linear, a personal list), say «in Mizarel» the first times, or add a rule that says which one to use.

## Languages

The memory is written in one language for the whole team (an admin picks it on the People page; English by default). `memory_context` tells the agent which one, and agents write in it whatever language they talk to you in. If you picked a language for your interface, `memory_context` also tells your agent to report in that language.

## Bringing in what you already know

The Connect page has a prompt to paste into your agent once: it collects what your agent already knows (CLAUDE.md, AGENTS.md, Cursor rules, notes in your repositories), keeps what the team needs, leaves out secrets and personal data, and writes it into Mizarel after checking for entries that already exist.
