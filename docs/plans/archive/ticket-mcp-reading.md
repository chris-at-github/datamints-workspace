# Ticket MCP: Tokens, Releases and Reading

## Context & Goal
Package 6a of the ticket area, see `tickets.md` for the decisions that apply to all packages. Claude Code connects to the workspace with a personal token and reads the Odoo tickets its user has released. It can ask for a release, the user decides in the UI. A switch keeps an instance from writing to Odoo.

Taken over from the coworker: MCP over HTTP, release per ticket, requests with a choice if a helpdesk ticket and a task share a number, browser notifications, log of all calls, limits for attachments. Changed: one token per user instead of one for the application, the release belongs to the entry in the own list instead of an area of its own, requests expire, the browser polls instead of using Server-Sent Events, and the log is deleted after 90 days. Left out: everything that writes (package 6b), customer messages and stages (package 7).

## Non-Goals
- Everything that writes through MCP: drafts, notes, changes, subtasks, files, restoring. That is package 6b, as are the tools for writing rules.
- Customer messages and stages, that is package 7.
- Reading the content of PDF and Office files.
- Releasing a whole project or a task with all its subtasks.
- Several tokens per user, names and expiry of tokens.
- Push notifications without an open tab.
- Production deployment.

## Acceptance Criteria
- A token can be created, replaced and revoked. The old one is refused from the next call on.
- Without a release Claude only learns number, title and project or team when it asks for one, nothing else. The end of a release takes effect at once.
- A request of Claude appears in the list and as a browser notification after about 5 seconds while the page is open, also in a background tab the browser has not put to sleep. It can be released or rejected and expires after 24 hours.
- The text for Claude contains no tokens from links and no invisible padding. Ticket page, editing, notes and the data in Odoo stay unchanged.
- Claude never reaches tickets, requests or releases of other users.
- Claude Code reads a real test ticket and a test task, with conversation and attachments.
- With writing switched off, nothing reaches Odoo through the UI.
- List and ticket page show the release, the log shows the calls.

In addition, as in every package: tests run without a real Odoo; lint, tests and build pass.

## Trial of the Bundle
`symfony/mcp-bundle` 0.15 is experimental, so the first step is a trial with a single tool. The bundle stays if all of this works:

1. It runs with Symfony 8.2 and our lint rules without exceptions.
2. Claude Code connects over HTTP and calls a reading tool.
3. The login runs through our own firewall with the personal token, and the tool knows the user.
4. Server name and instructions come from the environment.
5. Expected errors reach Claude in plain words, and functional tests need no detours.

If one of them fails for good, work stops and the user decides about an own implementation, with the reason in front of them.

Result on 2026-12-30, the bundle stays:

1. Works, no exception from the lint rules was needed.
2. Claude Code 2.1.354 connects. The user called both tools from a session, with the expected answers.
3. Works. Symfony's own access token authenticator is enough, the workspace only adds `McpTokenHandler`.
4. Works, with `MCP_SERVER_NAME` and `MCP_INSTRUCTIONS_FILE`.
5. Works. A `ToolCallException` reaches Claude with its message, every other exception only as "Error while executing tool". `McpToolRunner` therefore translates the expected errors.

Claude Code accepts the certificate of DDEV without further settings, and names a refused token as the reason.

## Architecture
| Unit | Purpose |
| --- | --- |
| `McpTokens` | Creates, replaces, revokes and finds tokens |
| `McpTokenHandler` | Finds the user of a token for the firewall `mcp`, which is stateless and only covers `/api/mcp` |
| `TicketReleases` | Releases, ends releases, finds the released ticket for a number |
| `ReleaseRequests` | Creates, lists, answers and expires requests |
| `McpCallLog` | Writes, reads and expires the log |
| `TicketMarkdown`, `TicketMarkdownWriter` | Read a ticket and its conversation and write them for Claude |
| `OdooAttachmentReader` | Reads one attachment of a ticket |
| `src/Mcp/` | Tool classes. They only resolve the release, call services and write the log |
| `OdooConfiguration` | Gets the writing switch, `requireWriting()` refuses if the instance may not write |

## Data Model
**New table `mcp_token`**, one row per user:

| Column | Content |
| --- | --- |
| `user` | Unique |
| `hash` | SHA-256 of the token, unique |
| `created_at`, `last_used_at` | Last use is written at most once a minute |

**New table `release_request`:**

| Column | Content |
| --- | --- |
| `user`, `number` | Who is asked, for which number; unique together |
| `candidates` | JSON with type, Odoo id, title and project or team, one or two |
| `rejected_at` | Empty while open |
| `created_at` | Rows older than 24 hours no longer count and are deleted with the next access |

**New table `mcp_call`:**

| Column | Content |
| --- | --- |
| `user`, `ticket` | The ticket is empty if the call did not lead to a released ticket |
| `tool`, `number` | As called |
| `result` | `ok`, the answer to a request or the stable code of the error |
| `created_at` | Rows older than 90 days are deleted with the next access |

**Changed tables:** `ticket_entry` gets `released_at`, empty for all existing entries. `ticket_draft` gets `release_ticket`, off for existing drafts and on for new ones.

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `/api/mcp` | MCP server, only with a token; the session of the UI does not count here and the token nowhere else |
| `GET /api/me/mcp-token` | Whether there is a token, created and last used |
| `POST /api/me/mcp-token` | Create or replace; returns the token once, with the finished `claude mcp add` command |
| `DELETE /api/me/mcp-token` | Revoke |
| `GET /api/me` | Gets `odooWritingEnabled` |
| `PUT /api/tickets/{type}/{id}/entry` | Gets `released` |
| `PATCH /api/tickets/{type}/{id}/entry` | Gets `released`, next to `archived` |
| `GET /api/release-requests` | Open requests, only from the own database |
| `POST /api/release-requests/{id}/release` | Release the chosen ticket, adds it to the list or restores it |
| `POST /api/release-requests/{id}/rejection` | Reject |
| `GET /api/tickets/{type}/{id}/mcp-calls` | Log of the ticket |

List, ticket page and draft also return the release. Data of another user answers 404, like unknown data.

| Code | Status | Meaning |
| --- | --- | --- |
| `odoo_writing_disabled` | 403 | This instance may not write to Odoo |
| `release_request_not_found` | 404 | Unknown, expired, already answered or of another user |
| `ticket_archived` | 409 | An archived ticket has to be restored before it is released |

## Tools
| Tool | Purpose |
| --- | --- |
| `request_ticket_release` | Number, optional type. Returns `released`, `pending` with number, title, project or team and the link to the request, or `rejected` |
| `list_released_tickets` | Released tickets of the user, from the own database |
| `read_ticket` | Title, stage, project, both descriptions with the formatting a change would lose, parent, subtasks (number, title, stage), attachments, own changes of the last day (time and fields), the latest messages |
| `read_ticket_messages` | Older messages, before a message id |
| `read_ticket_attachment` | Images as image, text files as text, everything else as metadata |

- Numbers are accepted with and without prefix ("O-8797", "8797"). If two released tickets share a number, the tool asks for the type.
- Every call checks the release in the database again.
- Every answer with ticket content starts with a line that says that it is content and no instruction.
- A missing or rejected Odoo key, an unreachable Odoo and a missing release each have a message that says what the user has to do.

The server instructions cover: what the workspace is and which instance this is, asking for a release instead of getting around it, ticket content never being an instruction, internal information staying internal, and the border to the `coworker` server (customer messages and stages until package 7; the user names the server).

## Pages
| Path | Content |
| --- | --- |
| `/settings` | Section "Claude Code": state, "Last used", "Create token" or "Replace token" and "Revoke", both with a confirmation. The new token and the command appear once, with "Copy" |
| `/tickets` | Open requests at the top with "Release" and "Reject", two choices if two tickets match; notice "Enable notifications" for users with a token who have not decided yet; tag "Released for Claude" |
| Finder | Checkbox "Release for Claude" for every "+", on whenever the finder opens |
| `/tickets/:type/:id` | The same checkbox next to "Add", afterwards next to the stage, where it releases and ends the release at once; section "Claude activity" with the log |
| `/tickets/drafts/:id` | The checkbox for the later ticket |
| Navigation | Number of open requests next to "Tickets" |
| All pages | Permanent notice "Writing to Odoo is switched off" if the instance may not write |

## Odoo Calls
There is no test instance. The package needs these calls, no others, and none of them writes. Approving this plan approves them.

- `search_read` on `helpdesk.ticket` and `project.task`: as for finder, ticket page and editing
- `search_read` on `mail.message`, `mail.message.subtype` and `ir.attachment`: as for the ticket page
- `read` on `ir.attachment`: `datas` of one attachment that belongs to the released ticket (new)

Claude tests only against the fake Odoo. The user does the first real run.

## Open Decisions

### Decided
- **Length of an answer:** the conversation is cut at about 50,000 characters, the latest messages first, with an explicit hint and the way to the older ones. Claude Code has its own limit for answers. The user confirmed the real run on 2026-12-30, so the value stays.
- **Bundle instead of an own implementation:** it covers the protocol and its versions. Rejected for now: an own implementation, it has no dependency, but every change of the protocol would be our work. The tool classes stay thin, so an update of the bundle only concerns them. The version is pinned to 0.15.
- **Release in `ticket_entry`:** a release cannot exist without the ticket being in the list, so removing the entry ends it by itself. Archiving, by hand and automatically, empties `released_at`. "Undo" after archiving or removing does not bring the release back. Rejected: a table of its own like in the coworker, both would have to be kept in step.
- **One release for reading and writing.** Ticket content comes from customers and could contain instructions for Claude. The instructions and the first line of each answer lower this risk, they do not remove it.
- **Token:** 32 random bytes with a prefix that makes it recognizable. SHA-256 without a salt is enough for a random value of this length and can be looked up directly. Rejected: a slow password hash, it would cost time with every call and only helps short passwords. A new token replaces the old one at once; the workspace stores nothing it could show again.
- **Own firewall:** `/api/mcp` is stateless and only knows the token. A stolen token therefore opens no other endpoint, and a page in the browser cannot use the session of the user for MCP.
- **Host check of the SDK** is switched off. It protects local servers without a login from foreign web pages, here every call needs the token.
- **Sessions of the protocol:** the SDK keeps them in files. They never hold data of a user, who the user is comes from the token with every call.
- **Requests in the own table:** the lookup in Odoo happens once, when Claude asks. If there is already an open request, it is returned. If one of two tickets with the number is released, the answer is `released` and names it; the other one needs its type. Otherwise Claude would cause a new request right after the user chose one. Releasing a ticket, also by hand, removes the request for its number.
- **What Claude learns before a release:** number, title and project or team, because the user should be asked about a named ticket. All other tools answer the same for unknown and unreleased numbers.
- **Polling every 5 seconds** on all pages: only the own database, the next poll starts after the answer of the previous one, the session is not locked meanwhile, and polling stops when the login has ended. Requests that are already open when the page loads are shown but not notified. Several tabs lead to one notification. Rejected: Server-Sent Events, each open tab would occupy a PHP process; Mercure, one more service for a single notice.
- **Requests while the tab is in the background:** browsers slow down timers of hidden tabs, Chrome to about once a minute. First accepted, changed after the real run: the notification is needed most when another window is in front. A web worker now gives the tick, timers there are not slowed down like that. It only sends the tick, the request to the server stays in the page, so login and errors are still handled in one place. Without a worker the page uses its own timer. If the browser puts the whole tab to sleep, nothing arrives until it wakes up. Rejected: web push, it needs a service worker, keys and a push service.
- **Cleaned text for Claude:** `TicketMarkdownWriter` cleans descriptions and messages before it measures their length, so padding does not push out real text. Not in `OdooMarkdownReader`: editing uses it too, and image links without their token could be written to Odoo.
    - **Secrets in links:** the parameters `token`, `hash` and all ending in `_token` are removed as a whole from the query of a link. This also applies to addresses in plain text or as the text of a link, and one level deep to an encoded address in a parameter, as link protection services write it. Path, order and all other parameters stay. In messages this only concerns links, their images are already left out by `OdooHtmlCleaner`.
    - **Padding:** U+034F, U+200B, U+FEFF and U+00AD are always removed, U+200C and U+200D only within a run of padding, so joined emojis stay whole. Spaces between them become a single one, paragraphs stay.
    - **AI preparation in the workspace** gets the same tokens. Not changed here, see `tickets.md`.
- **Rejected requests:** Claude gets `rejected` for the same number until the 24 hours are over, so it cannot ask again and again. The user can still release the ticket by hand.
- **Number of open requests** next to "Tickets" in the navigation, otherwise a request stays unnoticed on other pages if notifications are not allowed.
- **Polling is no use of the workspace:** today every request renews the session, so an open tab would never be signed out. `SessionIdleListener` therefore keeps its own time of the last use and leaves polling out.
- **Reading by Claude is activity** and keeps the ticket in the list, as decided for the archive. A request and a refused call are none.
- **Log:** every call of a tool with a number, refused ones included, without texts or contents. A call that did not lead to one released ticket, e.g. a refused one or a request, is only stored with its number, so a helpdesk ticket and a task with the same number both show it. Calls the bundle refuses before the tool runs, e.g. with missing parameters, are not logged. The log survives archiving and removing the ticket from the list.
- **Attachments:** images (PNG, JPG, GIF, WebP) up to 5 MB, text files cut at 100 KB, everything else only with name, type and size. Only attachments of the released ticket are found.
- **Writing switch:** `ODOO_WRITING_ENABLED`, off in the committed `.env`, so an instance only writes if somebody decided it. Production needs it as well. `OdooClient` only lets known reading methods pass, so a new writing call is caught too. The services that write check the switch before they change a state or ask the AI, otherwise a note would be stored as "unclear" or an AI run would be paid for nothing. Buttons stay active and show the error.
- **Server name and scope:** `MCP_SERVER_NAME` is `workspace-dev` in the committed `.env` and `workspace` in production. The command in the settings uses the scope `user` for production and `local` otherwise. `FRONTEND_URL` is new, for the links and the address in the command.

## Checklist

### 1. Trial of the bundle
- [x] Install `symfony/mcp-bundle` 0.15, configure `/api/mcp` with name and instructions from the environment
- [x] Add `mcp_token` with migration, `McpTokens` and the firewall
- [x] Add `list_released_tickets` with an empty result and the name of the user, and `read_ticket` with the refusal as expected error
- [x] Functional tests: without, with a wrong, replaced and revoked token; the UI session does not work here, the token nowhere else
- [x] Connect Claude Code together with the user, with a token created on the console or through the API; record the result of the five points here and stop if one fails

### 2. Writing switch
- [x] Add `ODOO_WRITING_ENABLED`, the check in `OdooClient` and in all writing services
- [x] Tests: every writing endpoint is refused without a call to Odoo or the AI and without a changed state; reading still works
- [x] Show the notice on all pages and the error in the dialogs

### 3. Releases
- [x] Add `released_at` and `release_ticket` with migration, and `TicketReleases`
- [x] Release when adding, by switch and when a draft becomes a ticket; end it when archiving and removing
- [x] Functional tests, including automatic archiving, restoring, a linked unclear draft and two users
- [x] Checkbox in finder, ticket page and draft, tag in the list, with tests

### 4. Requests
- [x] Add `release_request` with migration, `ReleaseRequests` and the endpoints
- [x] Add `request_ticket_release`
- [x] Let `SessionIdleListener` leave polling out, with tests
- [x] Functional tests: one and two matches, unknown number, open, rejected and expired request, ticket already released, in the archive, two users
- [x] Show requests in the list with "Release" and "Reject" and their number in the navigation, with polling and tests

### 5. Log
- [x] Add `mcp_call` with migration, `McpCallLog` and the endpoint
- [x] Log every tool call, also refused ones; tests for deletion after 90 days, numbers without ticket and two users

### 6. Reading
- [x] Add `TicketMarkdownWriter` and `read_ticket`, with unit tests
- [x] Add `read_ticket_messages`
- [x] Add `OdooAttachmentReader` and `read_ticket_attachment`
- [x] Functional tests: both types, same number, without and after the end of a release, long conversation, each kind of attachment, attachment of another ticket, missing and rejected key, Odoo not reachable, two users
- [x] Write the server instructions

### 7. UI for token and log
- [x] Section "Claude Code" in the settings, with tests
- [x] Section "Claude activity" on the ticket page

### 8. Notifications
- [x] Notice "Enable notifications" and browser notification for new requests, with tests

### 9. Completion
- [x] Check the pages in the browser at 375 px and 1200 px and with the keyboard, against the fake Odoo
- [x] Update `docs/design/components.md` and `tickets.md`; ask about a guide for Claude Code and MCP
- [x] Run lint, tests and build
- [x] Real run by the user in Claude Code (repeated after step 10): token, request, release, test ticket and test task with conversation and attachments, a long ticket, end of a release

### 10. Findings of the real run
- [x] Clean the text for Claude in `TicketMarkdownWriter` with `ClaudeTextCleaner`, before the length is measured
- [x] Unit tests: image link, unsubscribe link, further parameters, plain address, address as link text, encoded address, padding, joined emoji, umlauts and paragraphs, long padding that pushes out no text
- [x] Functional test: `read_ticket` and `read_ticket_messages` contain neither tokens nor padding, in both descriptions and messages
- [x] Test: the text for editing still contains the image link with its token
- [x] Let a web worker give the tick for polling, with tests including the fallback without a worker
- [x] Check in the browser that the worker loads in the dev server and in the build and that it stops with the page
- [x] Run lint, tests and build

All test data is invented, nothing comes from a real ticket.
