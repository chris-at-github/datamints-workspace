# Notes and Automatic Archiving (Package 5b)

## Context & Goal
Second part of the fifth work package of the ticket area, see `tickets.md` for the decisions that apply to all packages. The user pastes a text on a ticket of their own list, the AI improves it, and it goes to Odoo without further steps: as an internal note, or worked into one of the two descriptions. Own notes can be changed the same way. Extensive editing is done in Odoo. Tickets without activity move to the archive when the list is opened.

The first version (checklist 1 to 6) had a large form for notes with a separate AI section, next to the edit page of package 5a. The user tested it in the real Odoo on 2026-12-30: everything works, but it is too much interface for the purpose. Checklist 7 to 10 replaces both by small dialogs. Most of the backend stays.

Taken over from the coworker: the rules for notes, posting as internal note (`mail.mt_note`), Markdown as input, the AI switched on by default. The coworker does this mainly through MCP, so there is no dialog to copy. Changed: a lost answer cannot lead to a second note, and own notes can be changed. Left out: moving the ticket to "In Bearbeitung" with a note (stages are package 7) and the rules that only concern a session with Claude Code.

## Non-Goals
- Deleting notes, that stays in Odoo.
- Changing notes of colleagues, messages to customers and notes with mentions or images.
- Mentions (`@person`) and other notifications.
- Restoring a previous version of a note.
- Adding files to a note that is already posted, or removing them from it.
- Reworking the layout of the ticket page. The user wants to do that, but not in this package.
- Messages to customers and stages, that is package 7.
- Editing a whole ticket by hand in the workspace, including its title. That is done in Odoo.
- Changing how new tickets are prepared: "New ticket" already has the AI checkbox on by default, and the draft before the ticket stays.
- Notes through MCP, that is package 6.

## Acceptance Criteria
Confirmed by the user on 2026-12-30:

- **K1:** "New note" and "Edit" each open a small dialog with a text field, an AI checkbox that is on and can be switched off, and an optional instruction. The note also has files.
- **K2:** With the checkbox one click is enough, then the improved text is in Odoo. Only the description the customer sees shows a comparison first.
- **K3:** The AI always gets the title, both descriptions and the conversation. If older messages are left out, the dialog says so.
- **K4:** With a contradiction nothing is written. The version of the AI can be applied without another run, or the user adapts the text.
- **K5:** Without the checkbox no AI runs. A note is posted unchanged, for a description the text is appended.
- **K6:** If the AI or Odoo fails, no text is lost and no note is posted twice.
- **K7:** In descriptions everything else stays word for word, and nothing internal gets into the description for the customer. "Undo" restores the previous version.
- **K8:** Further questions before writing only appear if formatting would be lost or the text was changed in Odoo at the same time.
- **K9:** Everything can be used at 375 px, at 1200 px and with the keyboard. Lint and tests pass.
- **K10:** The user confirms the flow in the real Odoo with a test ticket and a test task, including a deliberate contradiction.

Still valid from the first version:

- Notes are only possible on active tickets of the own list, without the customer seeing them or getting an email. Archived tickets and tickets that are not in the list are read-only.
- The upload with the note "Files added" stays as it is.
- Own notes can be changed, also those written in Odoo, except with mentions or images.
- Tickets without activity for 10 days move to the archive when the list is opened, drafts never. Opening a ticket page counts as activity.
- Tickets with notes or files that did not reach Odoo stay in the list and are marked there with a tag.
- Tests run without a real Odoo and a real AI.

## Architecture
| Unit | Purpose |
| --- | --- |
| `TicketNotes` | Creates, changes and discards own notes that are not posted |
| `TicketNotePoster` | Sends a note with its files, checks after a lost answer whether it arrived |
| `TicketNoteEditor` | Reads and changes notes that are in Odoo |
| `EditableNotes` | Decides which messages the user may change |
| `TicketFileUploader` | Sends one file to Odoo, for notes and for "Files added" |
| `OdooNoteWriter` | Every call that posts or changes a note; also used for "Files added" |
| `TicketNoteAssistant` | Asks the AI to word a note, stores nothing |
| `TicketTextAssistant` | Asks the AI to work a text into a description, stores nothing |
| `backend/prompts/ticket-note.md`, `ticket-edit.md` | Rules for notes and for existing tickets, in German |
| `TicketArchiver` | Archives the entries without activity |

A file belongs to a draft, a ticket or a note.

The browser runs the steps: ask the AI, then write with the existing endpoints. If the page is closed in between, nothing was written. Rejected: one endpoint that does both, it would have to answer "contradiction", "formatting loss" and "changed in Odoo" as well, and the checks for lost answers already exist in the endpoints for writing.

In the frontend a module `TicketInput` holds what both dialogs share: text field, AI checkbox, instruction, progress and the view for a contradiction. "New note", "Edit note" and "Edit" build on it.

**Removed:** the route `/tickets/:type/:id/edit` with `TicketEditor`, `EditAssistant` and their hooks, `NoteForm` and `use-ai-run`. **Kept:** `AiPanel` and `MarkdownField` (drafts), `TextChange`, `ConflictDialog`, `DiscardDialog`, "Recent changes" with restoring.

## Data Model
New table `ticket_note`, one row per note sent from the workspace:

| Column | Content |
| --- | --- |
| `user`, `ticket` | Who wrote it and where, only this user sees the row |
| `text` | Markdown, emptied once Odoo has the note |
| `state` | `waiting`, `posting`, `unclear`, `posted` |
| `message_key` | Random Message-Id sent to Odoo, finds the note again after a lost answer |
| `posting_started_at` | Identifies the attempt, as with files |
| `odoo_message_id` | Set once posted; marks notes from the workspace |
| `created_at` | |

`ticket_file` gets a nullable `note`. Files of a note do not appear among the files of the ticket that wait for "Files added".

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `GET /api/tickets/{type}/{id}/notes` | Own notes that are not posted, with their files |
| `POST /api/tickets/{type}/{id}/notes` | Store a note, returns its id |
| `PUT /api/ticket-notes/{note}` | Change the text of a note that is waiting |
| `POST /api/ticket-notes/{note}/files` | Upload one file |
| `POST /api/ticket-notes/{note}/posting` | Send it to Odoo; for an unclear note first ask Odoo whether it arrived |
| `DELETE /api/ticket-notes/{note}` | Discard a note that is waiting |
| `POST /api/tickets/{type}/{id}/notes/suggestion` | Text, `instruction` and names of the files; returns `text`, `contradiction` and `feedback` |
| `POST /api/tickets/{type}/{id}/suggestion` | `field` (`description` or `internalDescription`), pasted text and `instruction`; reads the ticket from Odoo and returns the changed texts, the versions they are based on (hash and formatting that would be lost), `contradiction` and `feedback` |
| `GET` and `PATCH /api/tickets/{type}/{id}/texts` | From 5a, unchanged; also used to append a text without the AI |
| `GET /api/tickets/{type}/{id}/messages/{message}/text` | An own note as Markdown, with hash and formatting that would be lost |
| `PATCH /api/tickets/{type}/{id}/messages/{message}/text` | New text, hash it is based on, `acceptFormattingLoss` |

The messages of the conversation get a flag `editable`, the conversation gets `isTooLongForAi`. `includeConversation` is gone from both suggestions. The entries of `GET /api/tickets` get `hasUnpostedNotes` and `hasWaitingFiles`. `GET /api/tickets/{type}/{id}` records the activity of an active entry.

| Code | Status | Meaning |
| --- | --- | --- |
| `note_not_found` | 404 | Unknown or of another user |
| `note_locked` | 409 | The note is being posted, is unclear or already in Odoo |
| `note_may_be_posting` | 409 | Odoo may still be working on it |
| `note_rejected` | 422 | Odoo refused the note, the reason is in `detail` |
| `note_unclear` | 502 | Odoo did not confirm whether the note arrived |
| `note_not_editable` | 409 | Not an own note, or with mentions or images |
| `note_changed` | 409 | The note has another text in Odoo by now, nothing was written |

Further codes are those of the files, of package 5a and of the AI.

## Pages
No new routes, the edit page is removed.

| Place | Content |
| --- | --- |
| `/tickets/:type/:id` | "Edit …" in the header, "New note" above the conversation, the pencil on editable notes; unposted notes with "Open" and "Discard", only if there are any |
| Dialog "New note" | Text, files, "Improve with AI" (on), "Instruction" (optional); "Post". Also opens a note that was not posted |
| Dialog "Edit" | Choice "Description" (default) or "Internal description", text, "Improve with AI" (on), "Instruction" (optional); "Apply" |
| Dialog "Edit note" | Like "New note" with the current text, without files; "Save" |
| Contradiction | In the same dialog: the message of the AI and its version. "Back" returns to the own text, "Apply anyway" writes the shown version |
| Second dialog above it | Comparison for the customer, formatting loss, change in Odoo or the question before closing, one at a time |
| `/tickets` and `/tickets/archive` | Tags "Note not posted" and "Files not transferred" |

## Odoo Calls
There is no test instance. The package needs these calls, no others. Approving this plan approves them.

**Reading**
- `search_read` on `mail.message`: by the own Message-Id, and one note by its id with `body`, `author_id`, `create_uid`, `subtype_id`, `message_type`, `partner_ids`, `model`, `res_id`
- `search_read` on the ticket texts and the conversation for the AI, as in 5a, which includes `mail.message.subtype` to recognize internal notes

**Writing**
- `message_post` on `helpdesk.ticket` and `project.task`: internal note (`mail.mt_note`) with HTML body, `message_id`, `attachment_ids` and no recipients
- `create` on `ir.attachment`, as in package 3
- `write` on `mail.message`: only `body`, only of own notes

Claude tests only against the fake Odoo.

## Open Decisions

### Checked in the real run
Both work, confirmed on 2026-12-30 by the user and by the log: two notes posted and found by their Message-Id, one of them changed afterwards.

- **Changing a note through the API:** in the source of Odoo 19 an internal user may write messages of which they are the author, also with normal rights. Whether the live instance restricts this is only visible there. If it refuses, changing notes is left out and posting stays.
- **Own Message-Id:** in the source `message_post` accepts it and keeps it. After every posted note the workspace reads it by this id and writes an error to the log if Odoo does not find it, so a later update of Odoo is noticed as well.

### Decided with the rework (2026-12-30)
- **Two dialogs, one for notes and one for descriptions** (user). Rejected: one dialog with a choice of the target, a text could go to the wrong place.
- **The AI always gets the whole context** (user), so it notices contradictions and can place questions. The checkbox "Include conversation" is gone. This means that every run sends the conversation with internal notes and messages of the customer to the AI provider, up to now only after ticking the box. The limit of 50,000 characters stays, the latest messages first. The contents of files are not sent, only the names of those attached to the note.
- **Notes and the internal description are written without a preview** (user). They are internal, a note can be changed and a description can be undone.
- **Everything the customer sees is compared first:** the AI also reads internal notes, and "Undo" only helps after the customer could already see a mistake. This applies to the description and to the title, if an instruction changes it, also when the target is the internal description.
- **Without the AI** the text is appended to the description as it is, without a comparison: the user has just written it. The instruction is disabled then.
- **With the AI** the text is worked in where it belongs, everything else stays word for word. The title only changes if the instruction asks for it. Either a text or an instruction is enough for "Edit", a note needs a text.
- **Contradiction** (user): nothing is written, for notes too. Only real contradictions and questions without whose answer the text would be wrong count. They come in a field of their own, `contradiction`, so the program does not have to interpret the feedback. Rejected: posting a note anyway and reporting afterwards.
- **Smaller hints** (`feedback`) appear after writing as a message on the ticket page that stays until it is closed. A toast would disappear before it is read.
- **AI fails:** nothing is written, the text stays in the dialog. The user tries again or switches the AI off.
- **Odoo fails after the AI run:** the version of the AI is kept, "Retry" does not start another run. For a note this version is stored with it and waits on the ticket. Changing the text or the instruction discards it.
- **Changed in Odoo meanwhile:** the server reads the ticket right before the AI run, so the gap is only a few seconds. The dialog then offers "Overwrite" and "Start again", which works the text into the newer version. When a text is only appended, no question is needed: it is appended to the newer version.
- **Undo:** the toast after changing a description offers it, "Recent changes" does so for a day. It uses the restoring of 5a, with its conflict check. Notes have no undo.
- **Editing by hand** of title and descriptions moves to Odoo, the ticket page has the link. A typo in a description is corrected there or with an instruction.
- **Notes written in Odoo** can be changed as well, now that changing works. The condition on `ticket_note` is dropped.

### Decided in the first version
Points that the rework replaced are removed.
- **Dialog instead of a page:** notes are short, and the user stays on the ticket. Rejected: a page as in 5a, and a form directly on the ticket page, which is crowded already.
- **At most two dialogs:** a conflict replaces the comparison instead of opening above it. Escape only closes the upper dialog. Closing a dialog, also by Escape or a click outside, asks first as soon as there is changed text or a file. While the AI runs or the note is being posted it cannot be closed.
- **Protection against duplicates:** every note gets a random Message-Id before it is sent. After a lost answer the workspace asks Odoo for exactly this id. Found means posted, not found after the waiting time of 60 seconds means it can be sent again. Rejected: comparing text and time, two equal notes or a cleaned HTML would lead to wrong results.
- **Stored only with "Post":** until then text and files exist in the browser, with a question before closing the dialog or leaving the page. "Post" stores the note first, so text and files survive an error and wait on the ticket. Rejected: saving while typing, a note is short.
- **Files:** they are uploaded after "Post" was pressed, because they belong to the stored note. If Odoo refuses one, the note is not posted, because its text may refer to the file. This differs from "Files added", where the accepted files arrive. Limits and types are those of package 3.
- **Emails:** the subtype "Note" is internal, and no recipients are sent. Only followers who subscribed to notes are notified, as with "Files added".
- **Marking a changed note:** Odoo's own interface appends an empty element that shows "(edited)". The workspace writes the same, so colleagues see that a note was changed.
- **Editable** is an own note (`create_uid` is the user; `author_id` is a contact whose id the workspace does not know), internal, of the type `comment`, without recipients, mentions and images.
- **Conflict and formatting loss** are checked as in 5a, by the hash of the version the change is based on. They are shown as the second dialog.
- **No restoring for notes:** only the own text is affected. Can be added to `ticket_revision` later.
- **Rules for notes** come from `comment.md` of the coworker, without the parts about the session with Claude and closing the work. The AI leaves out credentials and personal data and points that out in the feedback.
- **Automatic archiving:** opening the list first archives all active entries whose last activity is more than 10 days ago, with a single update statement. It does not need Odoo. Restoring counts as activity, so a restored ticket does not disappear again at once.
- **Not archived automatically:** drafts, and tickets with own notes or files that did not reach Odoo yet. Otherwise unfinished work would disappear from the list. There is no message about archived tickets.
- **Activity:** posting and changing a note count, and opening the ticket page, so a ticket that is only read regularly does not disappear. AI runs do not count. The ticket page then moves the ticket to the top of the list, which is accepted. Opening an archived ticket neither counts nor restores it. The first tickets were added on 2026-12-29, so nothing is archived before 2027-01-08.
- **Tags in list and archive:** "Note not posted" for own notes that are not confirmed in Odoo, also unclear ones. "Files not transferred" for files without a note that are not in Odoo. With both, both tags are shown, at once and not only after 10 days. A ticket archived by hand keeps its tags, its notes can be used again after "Restore".

## Checklist

### 1. Archiving
- [x] Add `TicketArchiver`, call it when the list is opened
- [x] Record activity when the ticket page is opened
- [x] Tag "Files not transferred" in list and archive
- [x] Tests: limit of 10 days, opened, restored and archived ticket, waiting files, drafts, two users

### 2. Posting notes
- [x] Add `ticket_note` and the relation of `ticket_file`, with migration
- [x] Add `OdooNoteWriter`, split `TicketFileTransfer`
- [x] Add `TicketNotes` with endpoints: store, change, files, post, check after a lost answer, discard
- [x] Extend the fake Odoo by Message-Id and changing messages
- [x] Tag "Note not posted" in list and archive
- [x] Functional tests: both types, files, refused file, refused note, lost answer with and without arrival, two requests at once, archived and unlisted tickets, two users; waiting notes prevent archiving

### 3. Changing notes
- [x] Add `TicketNoteEditor` with endpoints, and `editable` in the conversation
- [x] Functional tests: conflict, formatting loss, notes of colleagues, customer messages, mentions, images, notes written in Odoo

### 4. AI
- [x] Add the prompt file and `TicketNoteAssistant` with endpoint; unit and functional tests

### 5. UI
- [x] Form module for notes with files and AI, dialog for new and unposted notes
- [x] Dialog to change a note, comparison and conflict shared with 5a
- [x] Second dialog: question before closing, focus and Escape
- [x] Conversation with "New note" and "Edit", list of unposted notes
- [x] Tests for posting, files, errors, lost answer, AI, undo, closing, changing and conflict

### 6. Completion
- [x] Check the pages and dialogs in the browser at 375 px and 1200 px and with the keyboard, against the fake Odoo and the fake AI
- [x] Update `docs/design/components.md` if components change; ask whether guides need an addition
- [x] Run lint, tests and build
- [x] First run in the real Odoo by the user, on a test ticket and a test task: post a note, with file, AI run, change it, no mail to the customer

### 7. Rework: backend
- [x] Always pass the conversation to the AI, remove `includeConversation`, add `isTooLongForAi`
- [x] Add `contradiction` to both answers and both prompts, separated from `feedback`
- [x] Suggestion for descriptions: field and pasted text as input, texts and versions read from Odoo, prompt for working a text in
- [x] Allow own notes written in Odoo
- [x] Tests: whole context, shortened conversation, contradiction, unchanged fields, internal notes marked for the AI, notes written in Odoo

### 8. Rework: notes
- [x] Module `TicketInput`: text, AI checkbox, instruction, progress, contradiction
- [x] Small dialogs "New note" and "Edit note", hints on the ticket page after posting
- [x] Tests: one click with and without AI, contradiction applied and adapted, AI and Odoo failing, retry without another run, files, closing

### 9. Rework: descriptions
- [x] Dialog "Edit" with the choice of the field, appending without AI, comparison for the customer, "Undo"
- [x] Remove the edit page and everything only it used
- [x] Tests: internal description direct, comparison for the description and a changed title, appending, formatting loss, change in Odoo, undo

### 10. Completion
- [x] Check in the browser at 375 px and 1200 px and with the keyboard, against the fake Odoo and the fake AI
- [x] Update `docs/design/components.md` and `tickets.md`, run lint, tests and build
- [x] Real run by the user on a test ticket and a test task (K10), including a note written in Odoo
