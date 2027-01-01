# Notifications for New Drafts and Neutral Fields

Small addition to package 6c (`ticket-mcp-drafts.md`), on the same branch and before its merge.

## Context & Goal
Claude Code creates drafts through MCP, but the user only notices them after reloading the list. The browser already reports when Claude asks for a ticket. It should also report a new draft, and an open ticket list should show it without a reload.

Fields in the database and the API also get neutral names, because the assistant behind the MCP server is not necessarily Claude.

## Non-Goals
- Notifications when Claude changes a draft, or writes notes, changes and subtasks.
- Notifications without an open tab (web push).
- Saving in the workspace whether notifications are switched on. The browser keeps the permission. Why the user had to give it again is still open, the user keeps an eye on it.
- Neutral texts in the UI, e.g. "Release for Claude", "Claude activity", the tag "Claude" or "Claude asks for …", and neutral names of classes, files and prompts. Wanted later, not scheduled.
- Updating the archive or other pages by themselves.

## Acceptance Criteria
- When Claude creates a draft, "New draft" with the title appears after about 5 seconds. The workspace has to be open in a tab, also in the background.
- A click on it opens the draft.
- One notification per draft, also with several tabs or if Claude repeats the call.
- Drafts that exist when the page loads, and drafts the user creates, lead to none.
- The text next to "Enable notifications" covers drafts as well and names no assistant: "See new drafts and ticket requests at once."
- An open ticket list shows the new draft without a reload.
- No field in the database or the API has "claude" in its name or as its value. Existing data is kept.

## API
| Endpoint | Change |
| --- | --- |
| `GET /api/notifications` | New, replaces `GET /api/release-requests`. Returns `requests` as before and `drafts` with `id` and `title` |
| `POST /api/release-requests/{id}/release`, `…/rejection` | Unchanged |

No new call to Odoo. The updated list reads the tickets from Odoo as with every reload, once per new draft.

## Renamed Fields
| Today | New | Where |
| --- | --- | --- |
| `by_claude`, `byClaude` | `by_assistant`, `byAssistant` | `ticket_draft`, its `previous_texts`, and the API for drafts, notes and messages |
| `claude_hash` | `assistant_hash` | `ticket_draft` |
| `claude_text_hash` | `assistant_text_hash` | `ticket_note` |
| `claude_files` | `assistant_files` | `ticket_note` |
| `undoable: "claude"` | `undoable: "assistant"` | API for drafts |

One new migration renames the columns and the key in `previous_texts`. The migrations that exist stay as they are, they have already run.

## Open Decisions
### Decided
- **Only new drafts, list without a reload:** chosen by the user.
- **"Assistant":** whoever works through the MCP server. "AI" stays the built-in preparation of the workspace, the two have to be told apart when undoing a change.
- **Neutral names:** what this package adds does not name Claude, neither in the UI nor in the API, because another assistant could use the MCP server as well. Wanted by the user.
- **One request for both:** every open page asks every 5 seconds, a second endpoint would double that. Rejected: a second poll for drafts.
- **Which drafts the answer has:** all that Claude created in the last 24 hours with `create_draft`, also archived ones and those that are a ticket by now. The page reports an id it has not seen before. If archived drafts were missing, restoring one would look like a new draft. Subtasks also use a draft internally, they are left out.
- **Click on a draft that is a ticket by now:** the draft page already leads on to the ticket.
- **Several tabs:** the notification has a tag with the id of the draft, so the browser shows it once, as with requests.
- **The list only updates on `/tickets`:** reloading an open draft page by itself could get in the way of typing.

## Checklist
### 0. Neutral fields
- [x] Rename the fields in the database, entities, DTOs and the frontend, with a migration that keeps the data; try it up and down on the development database
- [x] Adapt the tests

### 1. Backend
- [x] Add `GET /api/notifications` and remove `GET /api/release-requests`; it does not count as use of the session, as before
- [x] Functional tests: new draft, repeated call, own draft and subtask left out, archived and created ones stay, older than 24 hours, two users, no login

### 2. Frontend
- [x] Poll the new endpoint, notify about new drafts and open them with a click; tests: new, already there, without permission
- [x] Update the open ticket list when a new draft arrives, with a test
- [x] Change the text of `NotificationNotice`

### 3. Completion
- [x] Check in the browser against the fake Odoo: notification, click, list, at 375 px and 1200 px
- [x] Update `docs/design/components.md` if needed
- [x] Run lint, tests and build
- [x] Real run by the user: Claude creates a draft while the list is open and while another window is in front
