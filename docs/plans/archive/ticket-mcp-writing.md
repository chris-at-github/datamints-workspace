# Ticket MCP: Writing to Existing Tickets

## Context & Goal
Package 6b of the ticket area, see `tickets.md` for the decisions that apply to all packages. Claude Code can post and change internal notes, change title and descriptions, restore previous texts and create subtasks, always in tickets its user has released. It words the texts itself and gets the writing rules from the workspace.

Taken over from the coworker: notes as Markdown, rules from a tool, a change needs the version Claude has read, warning before formatting is lost, restoring for a day, subtasks released for Claude at once. Changed: Claude replaces single passages instead of sending the whole description, a lost answer leads to no second note or subtask, own notes can be changed, and the links of images keep their token. Left out: moving the ticket to "In Bearbeitung" with a note or change (stages are package 7), and files (package 6c).

## Non-Goals
- Drafts of new tickets and files through MCP, including team and project search. That is package 6c.
- Customer messages and stages, that is package 7.
- Deleting notes, tickets or subtasks.
- Restoring a previous version of a note.
- Subtasks as a draft, below a helpdesk ticket or below a subtask.
- Tokens in the texts the AI of the workspace gets, see `tickets.md`.
- Live update of a ticket page that is open while Claude writes.

## Acceptance Criteria
- Claude only writes to tickets the user has released. When the release ends, writing ends at once.
- No note and no subtask is created twice, even if the answer of Odoo gets lost.
- A text that changed in Odoo since it was last read is not overwritten.
- Passages that are not named stay unchanged, and links of images keep their token in Odoo.
- Every writing call is in the log, for changes with the fields.
- Notes by Claude are marked in the workspace, only for the user.
- A real run with a test ticket and a test task succeeds: note, change, restoring and subtask.

In addition, as in every package: tests run without a real Odoo; lint, tests and build pass.

## Tools
| Tool | Purpose |
| --- | --- |
| `get_writing_rules` | Rules for `note`, `change` or `subtask`, to be read before the first text of that kind |
| `post_note` | Posts an internal note. Returns its message id |
| `read_note` | An own note as Markdown, with its version and the formatting a change would lose |
| `change_note` | Replaces the text of an own note, needs the version from `read_note` |
| `change_ticket` | Changes one field: `title`, `description` or `internalDescription`. Needs its version. Returns the new version and the revision |
| `restore_ticket` | Writes the texts from before a revision back |
| `create_subtask` | Creates a subtask below a released main task and releases it for Claude. Returns number and link |

All of them take number and optional type like the reading tools. `create_subtask` refuses a helpdesk ticket. The ones that replace something are annotated as destructive, so Claude Code can treat them differently.

**`change_ticket`** takes either passages or a whole text:
- `passages`: list of `old` and `new`. Each `old` has to occur exactly once in the text Claude has read, otherwise nothing is written.
- `text`: only for the title and for an empty description. A complete rewrite is one passage with the whole old text.
- `acceptFormattingLoss`: only after the user agreed.

**`read_ticket`** additionally names the version of title and descriptions, the ids of the revisions, which messages are own notes that can be changed, and which of them Claude wrote.

## Rules for Claude
The server cannot enforce these, they are in the server instructions and in the writing rules:

- Title and description are visible to the customer. Claude shows the planned change in the chat and writes after the user agreed. Internal description, notes and subtasks are written directly.
- Content is only deleted after asking.
- Notes by Claude are changed directly, notes the user wrote only if the user explicitly asks for it.
- Restoring only if the user asks for it, also for own changes of the user.
- A contradiction between the text and the ticket is settled in the chat before anything is written.
- Nothing internal goes into title or description, no credentials or tokens go anywhere.

## Architecture
| Unit | Purpose |
| --- | --- |
| `src/Mcp/TicketWritingTools` | The writing tools. They only resolve the release, check the length of texts, call services and write the log |
| `McpToolRunner` | Gets a variant for writing calls that stores the log entry before the call |
| `Service/Ticket/Claude/ClaudeNotes` | Posts a note of Claude at most once, on top of `TicketNotes` and `TicketNotePoster` |
| `Service/Ticket/Claude/ClaudeSubtasks` | Creates a subtask at most once, on top of `TicketDrafts` and `TicketCreator` |
| `Service/Ticket/Claude/ClaudeTicketChanges` | Applies passages, checks versions, uses `TicketEditor` for writing and restoring |
| `Service/Ticket/Markdown/TicketLinkRestorer` | Puts the tokens back into links of a text Claude has written |
| `Service/Ticket/Claude/TicketLinks` | Collects the texts of the ticket an image or file could come from |
| `Service/Ticket/PromptReader` | Reads the rules, also for the prompts of the AI |

`TicketEditor`, `TicketNoteEditor`, `TicketNotePoster` and `TicketCreator` stay the only classes that write. `TicketEditor::change()` and `restore()` additionally return the revision.

## Data Model
| Table | Change |
| --- | --- |
| `ticket_note` | `claude_text_hash`, only for notes by Claude, finds a note that is sent again although its text is no longer stored; `posted_at`, for the hour a note is recognized |
| `ticket_draft` | `by_claude`, false for existing drafts |
| `mcp_call` | `details`, JSON list: the changed fields or the number of the new subtask, never a text |

## Endpoints
No new ones. Answers get more data, always only for the user who asks:

| Endpoint | New |
| --- | --- |
| `GET /api/tickets/{type}/{id}/conversation` | `byClaude` per message |
| `GET /api/tickets/{type}/{id}/notes` | `byClaude` per note that is not confirmed |
| `GET /api/tickets`, `GET /api/ticket-drafts/{id}` | `byClaude` per draft |
| `GET /api/tickets/{type}/{id}/mcp-calls` | `details` |

New errors for Claude, each with a hint what to do:

| Code | Meaning |
| --- | --- |
| `ticket_changed`, `note_changed` | Read again, then change the current text (exists already) |
| `passage_not_found`, `passage_ambiguous`, `passages_overlap` | Read again, name a longer passage or join the passages |
| `change_incomplete` | Neither or both of passages and text |
| `text_not_empty` | Use passages |
| `link_not_restorable` | A link of Odoo without its token cannot be assigned |
| `note_unclear`, `other_note_unclear`, `creation_unclear` | See "At most once" |
| `odoo_writing_disabled` | This instance may not write |

## Pages
| Path | Content |
| --- | --- |
| `/tickets/:type/:id` | Tag "Claude" next to "Internal note", also on a note that is not confirmed; "Claude activity" names the new actions with fields or number |
| `/tickets` and `/tickets/drafts/:id` | Tag "Claude" on a subtask that is not confirmed |

## Odoo Calls
There is no test instance. The package needs these calls, all of them are already used by the UI. Approving this plan approves that Claude Code causes them in released tickets:

- `message_post` on `helpdesk.ticket` and `project.task`: note
- `write` on `mail.message`: body of an own note
- `write` on `helpdesk.ticket` and `project.task`: title, description, internal description
- `create` on `project.task` with `default_get` and `onchange` before it, then `write` for `sale_line_id` and `display_in_project`: subtask
- `search_read` as for ticket page, editing and creating

Claude tests only against the fake Odoo. The user does the first real run, with `ODOO_WRITING_ENABLED=1`.

## Open Decisions

### To be checked in the real run
- **Passages:** whether Claude Code copies them exactly enough. If it often fails, the search could ignore differences in white space.

### Decided
- **Split:** existing tickets first, drafts and files are 6c. The two parts share little, and notes are used most.
- **Passages instead of the whole text:** what Claude does not name cannot change by accident, and long descriptions do not have to be repeated. Rejected: the whole text as in the coworker.
- **The description is still written as a whole**, because Odoo only knows the field. It goes through Markdown as in the UI, so the check for lost formatting stays. Invisible padding in it disappears with a change.
- **Version in the call:** `read_ticket` names it, Claude passes it on. Rejected: remembering the last read version on the server, because with two sessions the reading of one would cover the outdated text of the other. There is no way to overwrite a foreign change: after a refusal Claude reads the ticket again and works on the current text. This replaces "may overwrite after the user agreed" in `tickets.md`.
- **Tokens in links:** Claude reads links without them. Before writing, every address that equals a cleaned one of the ticket gets its original back. If the ticket has the same address with different tokens, they are put back in their order, and if their number does not match, the change is refused. Addresses of images and files in Odoo that the ticket does not know are refused, because nobody could open them. The same applies to notes and to subtasks, with the links of the parent. From the other texts of a ticket only images and files get their token: the token of any other link could open something the customer must not see.
- **At most once, notes:** the same text for the same ticket is the same note. If it is unclear whether it arrived, Claude sends it again, and the workspace first asks Odoo for it. This also covers an answer that got lost between workspace and Claude Code: a posted note is recognized for an hour. As long as a note is unclear, a note with another text is refused and the error names the unclear one, otherwise a reworded note would be a duplicate. A note Odoo certainly refused is discarded, Claude still has its text.
- **At most once, subtasks:** the same title below the same parent is the same subtask for an hour. An unclear one stays in the workspace as a draft. The user says there whether it exists, as today, and until then Claude creates no other subtask below this parent.
- **Restoring** is only possible as long as the text is the one the revision has written. Otherwise a later change would be lost, and the user decides in the UI, where both versions can be compared.
- **Own notes:** the same ones as in the UI. There is no previous version, so the rules are stricter for notes the user wrote.
- **Rules:** the parts for the content move from the prompts to files of their own, which the prompts include. The AI of the workspace gets exactly the same text as before, a test ensures that. Claude gets the rules with a short introduction that explains the terms of the AI. The rules for subtasks come from the coworker, only Claude uses them for now.
- **Tag "Claude"** is only shown to the user, not in Odoo and not to colleagues. It stays if the user changes the note later.
- **Log before the call:** an entry of a writing call is stored before Odoo is called, otherwise a crash would leave a change without a trace. Its result is `started` until the call has ended.
- **One release for reading and writing**, as decided in 6a. Tickets that are released already can be written to as soon as this version runs.
- **Prompt injection:** a customer could write instructions into a ticket, and now Claude can write. The release per ticket, the notice in front of every content, the rules and the confirmation in Claude Code lower the risk. They do not remove it.
- **Border to the coworker:** notes, changes and subtasks go through the workspace. Customer messages and stages stay with the server `coworker`, only if the user names it.

## Checklist

### 1. Basics
- [x] Add the columns for Claude and `details` with a migration
- [x] Let `McpToolRunner` store writing calls before they run, with tests for success, expected error and crash
- [x] Move the rules into files of their own, with `PromptReader`; test that the prompts of the AI are unchanged
- [x] Add `get_writing_rules` with the rules for subtasks

### 2. Links
- [x] Add `TicketLinkRestorer`; unit tests: image, several parameters, link in plain text, same address with one and with different tokens, unknown address, link without a token
- [x] Round trip test: read, clean, restore gives the original links

### 3. Notes
- [x] Add `ClaudeNotes` and `post_note`
- [x] Functional tests: posted, lost answer and repeated, answer lost on the way to Claude, two calls at once, another text while unclear, refused by Odoo, writing switched off, without and after the end of a release, two users
- [x] Add `read_note` and `change_note`; tests: own and foreign note, changed meanwhile, lost formatting, link with token

### 4. Changes
- [x] Name versions, revisions and own notes in `read_ticket`
- [x] Add `ClaudeTicketChanges` and `change_ticket`; tests: each field, several passages, not found, found twice, outdated version, lost formatting, empty and too long text, image link keeps its token, unchanged rest, lost answer
- [x] Add `restore_ticket`; tests: change of Claude and of the user, changed meanwhile, expired, of another user

### 5. Subtasks
- [x] Add `ClaudeSubtasks` and `create_subtask`
- [x] Functional tests: created and released, repeated, unclear, refused, below a subtask and a helpdesk ticket, parent not released, warnings after creating

### 6. UI
- [x] Tag "Claude" on messages, notes and drafts, with tests
- [x] New actions and details in "Claude activity", with tests

### 7. Completion
- [x] Update the server instructions
- [x] Check the pages in the browser at 375 px and 1200 px and with the keyboard, against the fake Odoo
- [x] Update `docs/design/components.md` and `tickets.md`
- [x] Run lint, tests and build
- [x] Real run by the user in Claude Code with a test ticket and a test task: note, repeated note, change of a description with an image, restoring, subtask, end of the release
