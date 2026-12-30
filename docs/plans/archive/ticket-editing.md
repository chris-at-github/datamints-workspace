# Ticket Editing

## Context & Goal
Package 5a of the ticket area, see `tickets.md` for the decisions that apply to all packages. Users change title, description and internal description of existing tickets, by hand or with an instruction for the AI. Before anything reaches Odoo they see what changes. The previous values can be restored for a day.

Taken over from the coworker: conflict check by comparing the last read values, warning before formatting is lost, unchanged HTML for restoring. Changed: the user edits in the UI instead of Claude, sees a comparison, and may overwrite a change made in Odoo after confirming it. Left out: moving the ticket to "In Bearbeitung" with a change, stages are package 7.

## Non-Goals
- Notes and automatic archiving, that is package 5b.
- Other fields such as stage, deadline, priority, tags or assignees.
- Restructuring an existing ticket by our rules for new tickets.
- Merging two versions of a text automatically.
- An editor with toolbar.
- Restoring changes of colleagues.
- Changes through MCP, that is package 6.

## Acceptance Criteria
- Title, description and internal description of helpdesk tickets, tasks and subtasks of the own list can be changed, by hand and with an instruction for the AI. Archived tickets and tickets that are not in the list are read-only.
- Only changed fields are written. Before that a dialog compares old and new. It only appears if something changed, and only shows the changed fields.
- Formatting that would be lost is named and has to be confirmed.
- A change made in Odoo meanwhile is never overwritten unnoticed, only after an explicit confirmation.
- The previous values can be restored unchanged for a day, also those that were overwritten.
- The AI only fills the editor. Nothing reaches Odoo without "Save".
- Tests run without a real Odoo and a real AI. Lint, tests and build pass. The user does the first real run.

## Architecture
| Unit | Purpose |
| --- | --- |
| `OdooMarkdownReader` | HTML of Odoo to Markdown, the way back of `OdooHtmlWriter` |
| `FormattingLossDetector` | Names what the HTML contains and Markdown cannot keep |
| `TicketEditor` | Reads the texts, checks for conflicts and loss, writes, restores |
| `TicketTextAssistant` | Asks the AI for a revised version, stores nothing |
| `backend/prompts/ticket-edit.md` | Prompt rules for existing tickets, in German |
| `Diff` (component) | Shows two texts with the differences marked |

## Data Model
New table `ticket_revision`, one row per change written by the workspace:

| Column | Content |
| --- | --- |
| `user`, `ticket` | Who changed what, only this user sees the row |
| `previous_values` | JSON with the changed fields as Odoo had them, descriptions as HTML |
| `written_hashes` | JSON with the hashes of these fields after writing, for the conflict check when restoring |
| `created_at` | Rows older than 24 hours are no longer offered, and deleted with the next access to the table |

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `GET /api/tickets/{type}/{id}/texts` | Title and both descriptions as Markdown; per field a hash of the value in Odoo and the formatting that would be lost |
| `PATCH /api/tickets/{type}/{id}/texts` | Changed fields, each with its new text and the hash it is based on; `acceptFormattingLoss` |
| `GET /api/tickets/{type}/{id}/revisions` | Own changes of the last 24 hours: time and previous texts |
| `POST /api/tickets/{type}/{id}/revisions/{revision}/restoration` | Write the previous values back, with the hashes of the versions the user has seen |
| `POST /api/tickets/{type}/{id}/suggestion` | Current texts of the editor, `instruction` and `includeConversation`; returns the revised texts and feedback |

| Code | Status | Meaning |
| --- | --- | --- |
| `ticket_changed` | 409 | A field has another value in Odoo than the one the change is based on, nothing was written |
| `formatting_loss` | 409 | Formatting would be lost and this is not confirmed, nothing was written |
| `change_rejected` | 422 | Odoo refused the change, the reason is in `detail` |
| `change_unclear` | 502 | Odoo did not answer, and it could not be checked whether the change arrived |
| `revision_not_found` | 404 | Unknown, expired or of another user |
| `ticket_not_in_list`, `ticket_archived` | 404, 409 | As with files |

The codes of the AI are those of package 4.

## Pages
| Path | Content |
| --- | --- |
| `/tickets/:type/:id` | Button "Edit"; section "Recent changes" with "Restore", only if there are any |
| `/tickets/:type/:id/edit` | Title, both descriptions with preview, section "AI" with instruction, "Include conversation" and undo; "Save" and "Cancel" |

Dialogs of the edit page:
- **"Save changes?"** compares old and new per changed field and names formatting that is lost. "Save" and "Cancel".
- **"Changed in Odoo"** shows the version in Odoo next to the own text for the fields in conflict. "Overwrite", "Reload" and "Cancel".

## Odoo Calls
There is no test instance. The package needs these calls, no others. Approving this plan approves them.

**Reading**
- `search_read` on `helpdesk.ticket` and `project.task`: `name`, `description`, `internal_description`
- `search_read` on `mail.message` and `mail.message.subtype` for "Include conversation", as for the detail page

**Writing**
- `write` on `helpdesk.ticket` and `project.task`: only `name`, `description` and `internal_description`, only the changed ones

Claude tests only against the fake Odoo.

## Open Decisions

### To be checked in the real run
- **Messages by Odoo:** Odoo may log a changed title in the conversation. That this sends no mail to the customer is expected, but not verified.
- **Read-back HTML:** Odoo cleans HTML when it is saved. The hashes are therefore taken from the values read after writing.

### Decided
- **Package 5 is split:** 5a editing, 5b notes and automatic archiving, each with its own plan and branch.
- **All fields together:** "Edit" opens title and both descriptions, "Save" writes them on purpose. Rejected: saving when a field is left, as with drafts, because the customer sees the description at once.
- **Own page instead of a mode of the detail page:** the back button works, and leaving with unsaved changes can be stopped in one place, as in the draft editor.
- **Unsaved changes** only exist in the browser, with a question before leaving. Rejected: a copy on the server, it could become older than Odoo.
- **Conflict check by hash:** the client sends the hash of the version it started from, the server compares it with Odoo right before writing. "Overwrite" sends the hash of the version the dialog showed. If the field changes once more, the hash does not match again and the dialog comes back with the newer version. No separate "force" switch is needed, it could overwrite something nobody has seen. Rejected: `write_date` of Odoo, notes and stages change it too.
- **Remaining gap:** Odoo has no "write only if unchanged". A change within the moment between check and write is not noticed.
- **"Reload"** takes over the version of Odoo only for the fields in conflict, other changes stay. "Cancel" keeps the own text in the editor. With a conflict in one field no field is written.
- **What is overwritten:** the revision always contains the value read right before writing, so an overwritten change of a colleague can be restored as well.
- **Restoring** writes the stored HTML unchanged. A dialog always compares it with the current text first, and points out if the field was changed since. The same conflict check as for saving applies. It creates a revision itself, so it can be undone.
- **Lost answer:** the revision is stored before writing and only removed if Odoo certainly refused. After a lost answer the ticket is read again: with a changed value the change arrived, otherwise the answer is `change_unclear`. Saving again is harmless, the value is replaced and not added.
- **Formatting loss:** the detector works with a list of what Markdown keeps, everything else counts as loss. Unknown elements of Odoo are then reported and do not disappear silently. Layout styles of pasted emails (width, margins) do not count. Rejected: a list of known losses like in the coworker.
- **Images** keep their source and lose size and layout, which is named. The preview leaves them out as before.
- **HTML to Markdown:** `league/html-to-markdown` (new package), from the vendor of `league/commonmark`. Checklists, nested lists, tables and strikethrough get own converters. Rejected: an own converter for everything, escaping and nesting are easy to get wrong.
- **Too long:** a description that exceeds the limit of 200,000 characters as Markdown, e.g. because of embedded images, cannot be edited here. The page says so and links to Odoo.
- **Comparison:** the package `diff` (new, frontend) marks changed words in the Markdown text. Differences are not only shown by color. Rejected: comparing the rendered HTML, much more complex and less exact.
- **AI:** it gets the current texts of the editor, the instruction and the title of the parent task. The conversation only with the checkbox, off by default. The latest messages come first, up to 50,000 characters, without attachments.
- **Internal notes in the conversation** are marked for the AI. The rules say that their content must never move into the description, because the customer sees it. The comparison before saving is the second check.
- **Rules for existing tickets:** structure and wording stay, only the instruction is carried out. The section "Anforderung durch Kunden" with the original text is not changed. Only the instruction is meant for the AI, requests in the other texts are content. This needs a prompt file of its own.
- **AI run:** nothing is stored, leaving the page discards the answer. The editor is locked meanwhile, the session is released as in package 4. Undo is one step in the browser and asks after manual changes.
- **Activity:** saving and restoring count, opening the editor and AI runs do not.
- **Title in the own list** is updated right after saving.

## Checklist

### 1. Conversion
- [x] Install `league/html-to-markdown`, add `OdooMarkdownReader` with checklists, nested lists, tables and strikethrough
- [x] Unit tests for the round trip Markdown, HTML, Markdown, and for HTML written by the editor of Odoo and by emails
- [x] Add `FormattingLossDetector` with unit tests

### 2. Editing API
- [x] Add `ticket_revision` with its migration
- [x] Read the texts with hashes and losses
- [x] Write changed fields with conflict check, loss check, revision, activity and handling of lost answers
- [x] List and restore revisions
- [x] Extend `FakeOdoo`; functional tests for both types, conflict, second conflict, loss, restoring, expiry, lost answer, archived and unlisted tickets, two users

### 3. AI
- [x] Add the prompt file and `TicketTextAssistant` with input and check of the answer, with unit tests
- [x] Add the endpoint, with functional tests for both settings of the conversation, marked internal notes and errors

### 4. UI
- [x] Add `Diff` with tests and show it on the component page
- [x] Move the Markdown field out of the draft module, so both editors use it
- [x] Add the edit page with both dialogs and the question before leaving
- [x] Add the section "AI" with undo
- [x] Add "Recent changes" with "Restore" to the detail page
- [x] Tests for saving, unchanged texts, conflict with all three choices, loss, AI, undo and restoring

### 5. Completion
- [x] Check the pages in the browser at 375 px and 1200 px and with the keyboard, against a fake Odoo and a fake AI
- [x] Update `docs/design/components.md`; ask whether guides need an addition
- [x] Run lint, tests and build
- [x] First changes in the real Odoo by the user, on a test ticket and a test task: save, conflict, formatting loss, restore, AI run, no mail to the customer
