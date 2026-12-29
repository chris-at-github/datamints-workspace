# Ticket Files

## Context & Goal
Third work package of the ticket area, see `../tickets.md` for the decisions that apply to all packages. Users attach files to a draft before its ticket exists, and to tickets of their own list. In Odoo the files arrive in an internal note, so the customer does not see them in the portal.

Taken over from the coworker: files belong to an internal note, extension and content are checked. Changed: the user uploads in the UI instead of Claude, 10 MB instead of 5 MB, more file types, text files do not have to be UTF-8 (Excel saves CSV files in another encoding), and Odoo only connects a file with the ticket when the note is posted. Left out: upload links for `curl`, they belong to package 6.

## Non-Goals
- Files the customer can see, they come with the customer messages in package 7.
- Deleting or changing files in Odoo.
- Pasting from the clipboard and images inside descriptions, see `../tickets.md`.
- Files in the dialog "New ticket"; they are added in the editor.
- An own text for the note, notes are package 5.
- Previews, and downloads through the workspace.

## Acceptance Criteria
- Files can be attached to drafts and to tickets of the own list.
- Only its author sees the files of a draft. When the ticket is created, they end up on the new ticket in Odoo.
- Waiting files can be removed. The local copy disappears after the transfer or when the draft is deleted.
- Files that are too large or not allowed are refused with a clear message.
- A failed transfer loses neither the ticket nor the file and creates no duplicate.
- Attachments can be opened from the detail page.
- Tests run without a real Odoo. Lint, tests and build pass.

## Data Model
New table `ticket_file`, one row per file that is not in Odoo yet:

| Column | Content |
| --- | --- |
| `user` | Who uploaded it, nobody else sees it |
| `draft` | The draft, empty once its ticket exists |
| `ticket` | The ticket, empty for a draft |
| `name`, `mime_type`, `size` | Name as uploaded, type from the check, bytes |
| `storage_name` | Random name of the local file |
| `state` | `waiting`, `transferring` or `unclear` |
| `transfer_started_at` | Set again before every writing call to Odoo |
| `odoo_attachment_id` | Stored as soon as Odoo returns it |
| `created_at` | Upload time |

The row and the local file are deleted when Odoo confirms the note.

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `GET /api/ticket-drafts/{id}` | Gets `files` |
| `POST /api/ticket-drafts/{id}/files` | Upload one file (`multipart/form-data`) |
| `GET /api/tickets/{type}/{id}/files` | Own files that are not in Odoo yet |
| `POST /api/tickets/{type}/{id}/files` | Upload one file, only for tickets in the own list that are not archived |
| `POST /api/tickets/{type}/{id}/files/transfer` | Send all waiting files to Odoo in one note, returns the files that are left |
| `DELETE /api/ticket-files/{id}` | Remove a waiting file |
| `GET /api/tickets/{type}/{id}/conversation` | Attachments get `url`, the download in Odoo |

A file, draft or list entry of another user answers 404, like an unknown one.

## Pages
| Path | Content |
| --- | --- |
| `/tickets/drafts/:id` | Section "Files" with button, drop area and the waiting files. "Create in Odoo" also sends the files |
| `/tickets/:type/:id` | "Add files" for tickets of the own list. Files that did not arrive show as "Not transferred" with "Retry" and "Remove". Attachments link to Odoo |

## Odoo Calls
There is no test instance. The package needs these calls, no others. Approving this plan approves them.

**Reading**
- `search_read` on `ir.attachment`: id, `res_model` and `res_id` of the files just sent, without contents

**Writing**
- `create` on `ir.attachment`, one file per call, linked to `mail.compose.message` and not to the ticket
- `message_post` on `helpdesk.ticket` and `project.task`: one internal note (`mail.mt_note`, text "Files added") with the ids of these files

Claude tests only against the fake Odoo. The user sends the first real files, to a test ticket and a test task.

## Open Decisions

All points are decided.

- **Internal note instead of files on the ticket:** the portal lists the files of a task that belong to no message (checked in the source of Odoo 19). Helpdesk is not public, its portal page could not be checked. Files of an internal note are not in that list.
- **Hidden until the note exists:** a file is created the way Odoo's own message composer does it, linked to `mail.compose.message` without a record. `message_post` then moves it to the ticket (checked in the source of Odoo 19). If the note fails, nothing is visible on the ticket, and Odoo cleans up unused files after a day. Rejected: creating the files on the ticket first like the coworker, a failed note would leave them visible to the customer.
- **Notifications:** the subtype "Note" is internal and not subscribed by default. Only followers who subscribed to notes are notified, once per transfer.
- **No duplicates:** a second `create` after a lost answer is harmless, the first file is never linked. For a lost answer to `message_post` the files become `unclear`. "Retry" then reads the stored attachment ids: a file that belongs to the ticket has arrived, the others are sent again. This check is possible 60 seconds after the call at the earliest, because Odoo may still be working. `transferring` older than 60 seconds counts as `unclear`, as with drafts.
- **One transfer at a time:** the state changes behind a row lock before Odoo is called, never while it is called. A second request gets 409. Files are only removed while they are `waiting`.
- **Partly failed transfer:** the note contains the files Odoo accepted, the others stay "Not transferred".
- **Transfer after creating:** the editor creates the ticket and then calls the transfer. If the browser is closed in between, the files wait on the ticket. Rejected: transferring within the creating request, ten large files could make it run for minutes and a lost answer would concern ticket and files at once.
- **Existing tickets** use the same way: upload to the workspace, then transfer. A failed transfer therefore does not need a new upload.
- **Storage:** in the file system, below `var/ticket-files`, changeable with the environment variable `TICKET_FILE_DIR`. The local name is random, the original name is only in the database. Rejected: the database, because every dump would contain the files. The production server needs a permanent folder that survives deployments and is part of the backup.
- **Limits:** 10 MB per file, 10 waiting files per draft or ticket. The UI uploads one file per request, so the limits of PHP and nginx only have to allow a little more than 10 MB.
- **File types:** PNG, JPG, WebP, GIF, PDF, CSV, TXT, LOG, JSON, MD, XLSX, DOCX, PPTX, ZIP, EML, MSG. Binary files are recognized by their signature, Office files also by their main entry in the ZIP archive. Text files must not contain NUL bytes. The check catches wrong extensions, it is no virus scan.
- **Opening:** a link to `/web/content/<id>?download=true` in Odoo. It needs a login in Odoo in the same browser, and Odoo checks the rights.
- **Components:** Base UI has no file input. `FileUpload` wraps a native `<input type="file">` with a button and drop area, `FileList` shows name, size, state and actions. Rejected: a library such as `react-dropzone`, the native events are enough.
- **Activity:** an upload counts as activity of the draft or list entry.

## Checklist

### 1. File storage
- [x] Add the entity, state enum and migration
- [x] Check name, size, extension and content, with unit tests per type
- [x] Store and delete local files, with `TICKET_FILE_DIR` and an own folder for tests

### 2. File API
- [x] Upload to drafts and to tickets of the own list, with limits and activity
- [x] List and remove files, delete them with their draft
- [x] Functional tests, including the separation of two users, a locked draft and an archived ticket

### 3. Transfer to Odoo
- [x] Extend `FakeOdoo` with `ir.attachment` create, `message_post` and lost answers
- [x] Move the files of a draft to its ticket when it is created or linked
- [x] Transfer with note, lock, check of unclear files and partial failure
- [x] Add `url` to the attachments of the conversation
- [x] Functional tests for both types, a second request, a refused file, lost answers and files Odoo has cleaned up

### 4. UI
- [x] Let the API client send form data
- [x] Add `FileUpload` and `FileList` with tests, show them on the component page
- [x] Add files to the draft editor and transfer them after creating
- [x] Add files, "Retry" and "Remove" to the detail page, link the attachments
- [x] Tests for upload, refusal, removal, transfer and retry

### 5. Completion
- [x] Check both pages in the browser at 375 px and 1200 px and with the keyboard, against a fake Odoo
- [x] Update `docs/design/components.md`; ask whether guides need an addition
- [x] Run lint, tests and build
- [x] First files in the real Odoo by the user: draft with files, existing helpdesk ticket and task; check the customer portal and that no customer mail is sent
