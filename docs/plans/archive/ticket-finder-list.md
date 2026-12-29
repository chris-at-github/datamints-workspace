# Ticket Finder and List

## Context & Goal
First work package of the ticket area, see `../tickets.md` for the decisions that apply to all packages. Users find Odoo tickets, add them to their own list and view them. The package only reads from Odoo, which makes it a safe start without a test instance.

Taken over from the coworker: the finder with its views and the way tickets are read. Changed: lists, favorites and pinned groups belong to a user, and every call runs with the user's own Odoo key. Left out: "Recently booked", because it needs the timesheet, and "Coworked", which the own list replaces.

## Non-Goals
- Writing to Odoo: no drafts, editing, notes or files.
- The release for Claude and automatic archiving, see `../tickets.md`.
- Groups and filters in the list.
- Opening or downloading attachments.
- Showing images of descriptions and messages. The text and a link to Odoo are enough here.

## Acceptance Criteria
- The finder offers favorites, "Recently worked", the search by team or project and entering a number, for helpdesk tickets and project tasks.
- A found ticket can be viewed, added to the list and removed from it. Odoo stays unchanged.
- Every user only sees their own list and favorites.
- The list has the latest activity first. Title and stage come from Odoo when it opens, with the last stored values if Odoo does not answer.
- Tickets can be archived and restored by hand.
- The detail page shows title, stage, description, internal description, conversation, attachments with name, type and size, and the subtasks of a project task with number, title and stage.
- Description and internal description are collapsed, read from Odoo when opened and not stored.
- A click on a subtask opens it for viewing. It only gets into the list with "Add".
- A missing or rejected Odoo key and an unreachable Odoo each show their own message.
- Tests run without a real Odoo. Lint, tests and build pass.

## Data Model
| Table | Content |
| --- | --- |
| `odoo_ticket` | Type, Odoo id (unique together), number, title, stage, group; shared by all users |
| `odoo_group` | Helpdesk team or project: type, Odoo id (unique together), name, customer; shared by all users |
| `ticket_entry` | User and ticket (unique together), added at, last activity at, archived at |
| `ticket_favorite` | User and ticket (unique together), created at |
| `group_usage` | User and group (unique together), pinned at, last used at |

## Endpoints
`{type}` is `helpdesk` or `project`, `{id}` the Odoo record id.

| Endpoint | Purpose |
| --- | --- |
| `GET /api/tickets?archived=1` | Own list or its archive, refreshed from Odoo; says whether the refresh worked |
| `PUT /api/tickets/{type}/{id}/entry` | Add to the list, also restores an archived entry |
| `PATCH /api/tickets/{type}/{id}/entry` | Archive or restore |
| `DELETE /api/tickets/{type}/{id}/entry` | Remove from the list |
| `GET /api/tickets/{type}/{id}` | Title, number, stage, group, parent, subtasks, link to Odoo, own state (added, archived, favorite) |
| `GET /api/tickets/{type}/{id}/descriptions/{field}` | `public` or `internal`, as safe HTML |
| `GET /api/tickets/{type}/{id}/conversation` | Messages and internal notes, attachments |
| `GET /api/ticket-finder/favorites` | Own favorites |
| `PUT`, `DELETE /api/ticket-finder/favorites/{type}/{id}` | Add or remove a favorite |
| `GET /api/ticket-finder/recently-worked` | Open tickets assigned to the user, 20 at most |
| `GET /api/ticket-finder/number/{number}` | Helpdesk ticket and project task with this number |
| `GET /api/ticket-finder/groups/{type}` | Pinned and recently used groups |
| `GET /api/ticket-finder/groups/{type}/search?query=` | Groups by name or customer from 2 characters, 15 at most, with the total |
| `GET /api/ticket-finder/groups/{type}/{id}/tickets?onlyAssigned=1` | Open tickets of a group, 100 at most; marks the group as used |
| `PUT`, `DELETE /api/ticket-finder/groups/{type}/{id}/pin` | Pin or unpin a group |

## Pages
| Path | Content |
| --- | --- |
| `/tickets` | List with "Add ticket", which opens the finder as a dialog |
| `/tickets/archive` | Archived tickets with "Restore" |
| `/tickets/:type/:id` | Detail page, also for tickets that are not in the list |

## Open Decisions
All points are decided.

- **Shared tickets, personal entries:** number and title of a ticket are the same for everybody, so they are stored once. Stored values only reach users who have the ticket in their list or favorites. Everything else is read with the user's own key, so the access rights of Odoo apply.
- **Number versus record id:** a helpdesk number is `ticket_ref` and can differ from the record id, a task number is the record id. URLs and tables use type and record id, the UI shows the number.
- **Adding twice** changes nothing and is no error. "Remove" deletes the entry, "Archive" keeps it. Both offer "Undo" in a toast instead of a question.
- **Activity:** adding and restoring set it. Viewing does not, it would reorder the list with every click.
- **Refreshing the list:** one call per ticket type for all entries together. If it fails, the list shows the stored values and an alert. A ticket Odoo no longer returns stays in the list, marked "Not available in Odoo". Archived Odoo records are included with `active_test: false`.
- **Safe HTML:** descriptions and messages contain HTML from customers and emails, which must not run in our page. The backend cleans it with `symfony/html-sanitizer` (new package) and an allow list of text formatting, lists, tables and links; images are dropped. Rejected: Markdown like in the coworker, because tables and nested lists suffer and only editing needs it; cleaning in the browser, because every client would have to remember it.
- **Three requests for the detail page:** the head is visible first, and an error in the conversation does not hide the rest. PHP answers requests of one session one after another, so this does not make the calls parallel. If it turns out slow, closing the session early is the next step.
- **Connection of a user:** one service creates the Odoo client for the signed-in user. A missing key gets the new code `odoo_key_missing`, a rejected key is remembered, so the existing notice appears.
- **Unknown ticket:** Odoo returns nothing for a missing ticket and for one the user may not read. Both answer 404 with `ticket_not_found`.
- **Finder as a module of its own:** it reports the chosen ticket to its caller. Package 2 uses its group search for the target and its ticket search for the parent task.
- **Pinned and recently used groups** are taken over from the coworker, because there are about 130 teams and 280 projects.
- **Vertical `Tabs`** are not taken over: in the coworker only the old ticket picker used them, the picker navigation has replaced them.
- **Loading in the UI:** the pages load through the route without waiting for Odoo, so they open at once. Dialog, descriptions and conversation load through the small hook `useLoad`. Rejected: a library like TanStack Query, its cache is not needed because everything should be fresh from Odoo.
- **Link to Odoo:** built from `ODOO_URL` with `/odoo/helpdesk.ticket/{id}` and `/odoo/project.task/{id}`. Rejected: own URL templates like in the coworker, they would be two more settings with the same content.
- **Live system:** there is no Odoo test instance. The package needs these reading calls, no others; browser tests of Claude run against a fake Odoo, the first real use is done by the user. Approved with this plan:
    - `search_read` on `helpdesk.ticket`, `project.task`, `helpdesk.team`, `project.project`, `mail.message`, `mail.message.subtype` and `ir.attachment` (without file contents)
    - `search_count` on `helpdesk.team` and `project.project`

## Checklist

### 1. Odoo connection
- [x] Add the service that creates the Odoo client of a user, with the codes `odoo_key_missing` and `odoo_key_rejected`
- [x] Extend `FakeOdoo` with tickets, tasks, groups, messages and attachments for two users

### 2. Finder API
- [x] Add entities and migration for tickets, groups, favorites and group usage
- [x] Read tickets by assignment, group and number, with unit tests for both types
- [x] Search groups, pin them and remember the recently used ones
- [x] Add the finder endpoints with functional tests, including the separation of two users

### 3. List API
- [x] Add the entry entity and its migration
- [x] Add, archive, restore and remove entries
- [x] Refresh the list from Odoo with fallback to the stored values
- [x] Functional tests for order, archive, failed refresh, unavailable tickets and two users

### 4. Detail API
- [x] Install and configure the HTML sanitizer, with tests for scripts, event handlers, unsafe links and images
- [x] Add the endpoints for head, descriptions and conversation
- [x] Functional tests for both types, subtasks, internal notes and unknown tickets

### 5. Finder UI
- [x] Take over `Ticket`, `TicketBadge`, `Picker` and `OptionList` with the variants of `Navigation`, and show them on the component page
- [x] Add the finder with its views and favorites, usable by keyboard, with tests

### 6. List and detail pages
- [x] Add the navigation entry and the list with loading, empty and error states
- [x] Add archive, restore and remove with "Undo"
- [x] Add the archive page
- [x] Add the detail page with "Add", collapsed descriptions, conversation, attachments and subtasks
- [x] Tests for adding, archiving, the read-only view of a subtask and error messages

### 7. Completion
- [x] Check all pages in the browser at 375 px and 1200 px and with the keyboard, against a fake Odoo
- [x] Update `docs/design/components.md`; ask whether guides need an addition
- [x] Run lint, tests and build
- [x] First use against the real Odoo by the user
