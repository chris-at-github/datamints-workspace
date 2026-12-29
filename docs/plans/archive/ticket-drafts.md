# Ticket Drafts

## Context & Goal
Second work package of the ticket area, see `../tickets.md` for the decisions that apply to all packages. Users prepare a ticket as a local draft and create it in Odoo as a helpdesk ticket, a project task or a subtask. It is the first package that writes to Odoo, and there is no test instance.

Taken over from the coworker: raw text, Markdown fields that save themselves, Odoo defaults for new tickets, the helpdesk stage without a mail. Changed: a draft can start without raw text, the raw text is not appended by default, the mail check also covers tasks, a lost answer cannot lead to a duplicate. Left out: transfer into an existing ticket with its field decisions, "Transfer again" and "Unlink", because package 5 edits existing tickets.

## Non-Goals
- Files, AI preparation and the release for Claude, see `../tickets.md`.
- Changing tickets that already exist in Odoo.
- Subtasks below a draft, and choosing the parent task in the draft.
- Choosing assignees, priority or deadline.
- A Markdown editor with toolbar.
- Deleting anything in Odoo.

## Acceptance Criteria
- A draft can be created, edited, archived, restored and deleted. Only its author sees it.
- The target is a helpdesk team, a project or, for a subtask, its parent task.
- Title, description and internal description arrive in Odoo. Headings, lists, links and checkable checklists are kept.
- Customer and sale order line are set as when creating the ticket in Odoo, where Odoo knows them.
- Creating a ticket sends no automatic mail to the customer.
- After creating, the ticket is in the list and its detail page opens. The author can still open the raw text.
- A double click, a second tab and a timeout do not create a duplicate.
- After an error the draft is kept, and the message names the reason.
- Tests run without a real Odoo. Lint, tests and build pass.

## Data Model
New table `ticket_draft`:

| Column | Content |
| --- | --- |
| `user` | The author |
| `title`, `raw_text`, `description`, `internal_description` | Texts, the descriptions as Markdown |
| `include_raw_text` | Append the raw text to the description, off by default |
| `target_group` | Team or project, empty until chosen; not used for a subtask |
| `parent` | Parent task of a subtask, a ticket of the own list |
| `state` | `open`, `creating`, `unclear` or `created` |
| `creation_started_at` | Start of the last attempt, set again directly before `create` |
| `odoo_id` | Record id, stored as soon as Odoo returns it |
| `ticket` | The created ticket, set when it has been read back |
| `created_at`, `last_activity_at`, `archived_at` | As for a list entry |

A created draft leaves the list and stays as the place of the raw text. The ticket gets a normal `ticket_entry`.

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `GET /api/tickets` | Gets `drafts` next to `tickets`, also with `archived=1` |
| `POST /api/ticket-drafts` | Create from title and raw text, or as a subtask with a parent |
| `GET /api/ticket-drafts/{id}` | One draft |
| `PATCH /api/ticket-drafts/{id}` | Change the sent fields, the target, or archive and restore |
| `DELETE /api/ticket-drafts/{id}` | Delete for good |
| `POST /api/ticket-drafts/preview` | Markdown to safe HTML |
| `POST /api/ticket-drafts/{id}/ticket` | Create the ticket in Odoo, returns type, id and warnings |
| `GET /api/ticket-drafts/{id}/matches` | Unclear draft: matching tickets in Odoo |
| `PUT /api/ticket-drafts/{id}/ticket` | Unclear draft: link one of the matches |
| `DELETE /api/ticket-drafts/{id}/lock` | Unclear draft: open it again |
| `GET /api/tickets/{type}/{id}` | Gets `rawText`, only for the author of the draft |

A draft of another user answers 404, like an unknown one.

## Pages
| Path | Content |
| --- | --- |
| `/tickets` | "New ticket" opens a dialog with title and raw text; drafts are in the list with the tag "Draft" |
| `/tickets/archive` | Also archived drafts |
| `/tickets/drafts/:id` | Editor with title, descriptions with preview, raw text, target and "Create in Odoo" |
| `/tickets/:type/:id` | "New subtask" and the raw text |

## Odoo Calls
There is no test instance. The package needs these calls, no others. Approving this plan approves them.

**Reading**
- `default_get` and `onchange` on `helpdesk.ticket` and `project.task`; `onchange` calculates and stores nothing
- `search_read` on `helpdesk.stage`, `project.task.type` and `project.project`, and with further fields on `helpdesk.ticket` and `project.task`

**Writing**
- `create` on `helpdesk.ticket` and `project.task`, one record per click on "Create in Odoo"
- `write` on the record just created: `sale_line_id`, and `display_in_project` for a subtask

Claude tests only against the fake Odoo. The user creates the first real tickets, with helpdesk team 100 and project 444 as in the coworker, and deletes them afterwards.

## Open Decisions

All points are decided.

- **A table of its own for drafts.** Rejected: a list entry without a ticket, because every use of an entry would have to handle the missing ticket.
- **Title and raw text** are both optional, one of them is required. The raw text never changes after that and prefills the description. A subtask starts empty with a fixed parent. Creating in Odoo needs a title and a target.
- **Raw text and the customer:** the customer can see the description in the portal. The prefilled description therefore contains the raw text until the user edits it, so the field itself is marked "Visible to the customer". The checkbox appends the raw text below "Anforderung durch Kunden", as escaped text and not as Markdown.
- **Saving:** every field saves itself when it is left, "Create in Odoo" waits for running saves. Only the changed field is sent. In two tabs the last change of a field wins.
- **List:** drafts are sorted in by their last activity, a change counts as activity. The API sends them separately, so they also show when Odoo does not answer.
- **Archive and delete:** archiving offers "Undo", deleting asks first, because a draft exists nowhere else.
- **Subtasks:** "New subtask" shows on project tasks that are in the own list and are not subtasks themselves. The API checks both, the second one again in Odoo when creating.
- **Mail to followers:** a new task takes over the followers of its project, which can include contacts of the customer. Odoo notifies those who subscribed to "Task created", and the stage check does not cover this. Accepted for this package, it has not been a problem in the coworker so far. The user looks at the followers of the first real task. Rejected: suppressing the message through the Odoo context, which would have to be tried on the live system first.
- **Odoo defaults:** `default_get`, then `onchange` for the team or project, as Odoo's form does. If the sale order line stays empty, it comes from the project. A subtask gets no assignees, the priority of the parent and its deadline. Without a deadline or with a passed one it is the end of the day in 7 days, in the time zone of the Odoo user.
- **Stage without mail:** helpdesk tickets start in the stage `ODOO_HELPDESK_STAGE` ("Neu ohne Mail"), tasks in the default stage, subtasks in the first stage of the project. A missing stage or one with a mail template stops before anything is created.
- **One creation at a time:** the state changes from `open` to `creating` before Odoo is called. Checking and changing the state is one step behind a short row lock. A second request gets 409. Rejected: holding the lock during the call, it would be lost with the connection; a conditional update, because MariaDB reports no changed row if the time stays the same.
- **Start of the 60 seconds:** they count from the `create` call, which waits 30 seconds at most. Slow reading calls before it could otherwise use them up. Directly before `create`, `creation_started_at` is set again. This only happens if the draft is still `creating` and still has the start time of this attempt, otherwise nothing is created. The state alone is not enough: the draft could have been opened and started again in the meantime.
- **Lost answer:** only an error that Odoo itself reports proves that nothing was created, the draft is then `open` again. A timeout, a gateway error or an unreadable answer to `create` makes it `unclear`, and so does `creating` older than 60 seconds. An unclear draft cannot be changed.
- **Resolving an unclear draft:** the workspace searches for tickets created by the user since the attempt, with the same title and target, and leaves out those already linked. The user links one or opens the draft again. Opening is possible 60 seconds after the attempt at the earliest, because Odoo may still be working. Rejected: linking automatically, a title is no proof.
- **After `create`:** the record id is stored first. If a later step fails, the ticket exists. A failed sale order line or project flag is a warning. If reading the ticket back fails, "Create in Odoo" continues from there and does not create again.
- **Markdown** is converted in the backend with `league/commonmark` (new package) and own renderers for Odoo's checklists and tables. HTML in the text is shown as text. Line breaks are kept, unlike in the coworker, because without the AI preparation the raw text of an email would become one long line. The preview uses the same conversion and the existing `OdooHtmlCleaner`. Rejected: `marked` in the browser like in the coworker, because MCP needs the conversion later as well.
- **Finder:** the target uses `GroupChoice` of the finder, choosing a target marks the group as used.

## Checklist

### 1. Draft API
- [x] Add the entity, state enum and migration
- [x] Create, read, change, archive, restore and delete drafts, with target and parent
- [x] Add drafts to the list and the archive
- [x] Functional tests, including the separation of two users and the list without Odoo

### 2. Markdown
- [x] Install `league/commonmark` and convert to Odoo HTML, with unit tests for nested checklists, tables, links and HTML in the text
- [x] Convert the raw text, with unit tests for special characters and empty lines
- [x] Add the preview endpoint

### 3. Create in Odoo
- [x] Let the Odoo client tell an error reported by Odoo from an unclear answer, with unit tests
- [x] Extend `FakeOdoo` with defaults, stages, create, write and a lost answer
- [x] Read defaults and stage, with the check for mail templates
- [x] Create helpdesk tickets and tasks, with sale order line and list entry
- [x] Create subtasks with priority, deadline and project flag
- [x] Find matches, link them and open an unclear draft again
- [x] Functional tests for both types, subtasks, missing stage, mail template, second request, overtaken attempt, lost answer and failed later steps

### 4. Draft UI
- [x] Take over `Composer` and show it on the component page
- [x] Add the dialog "New ticket" and drafts in the list and archive
- [x] Add the editor with saving, preview, raw text and target
- [x] Add "Create in Odoo" with warnings, errors and the unclear state
- [x] Add "New subtask" and the raw text to the detail page
- [x] Tests for saving, creating, errors and the unclear state

### 5. Completion
- [x] Check all pages in the browser at 375 px and 1200 px and with the keyboard, against a fake Odoo
- [x] Update `docs/design/components.md`; ask whether guides need an addition
- [x] Run lint, tests and build
- [x] First tickets in the real Odoo by the user: helpdesk ticket, task and subtask
