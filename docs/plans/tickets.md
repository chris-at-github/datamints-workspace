# Tickets (Overview)

## Context & Goal
The coworker has two areas for the same Odoo ticket: Ticket Forge prepares new tickets, Ticket Access releases existing ones for Claude Code. The workspace combines them in one ticket area with one ticket object, usable in the UI and through MCP.

This document collects the decisions for the whole area. Each work package gets its own plan and branch:

1. **Finder and list:** search tickets in Odoo, add them to the own list, view them (`archive/ticket-finder-list.md`).
2. **Drafts:** prepare new tickets locally and create them in Odoo, including subtasks (`archive/ticket-drafts.md`).
3. **Files:** attach files, also to a draft before its ticket exists (`archive/ticket-files.md`).
4. **AI preparation:** structure the raw text and refine it with a prompt (`archive/ticket-ai-preparation.md`).
5. **Editing and notes**, in two parts:
    - **5a Editing:** change tickets by hand or by prompt, restore previous versions (`archive/ticket-editing.md`). Its edit page is replaced in 5b.
    - **5b Notes:** small dialogs that improve a pasted text with the AI and write it as a note or into a description; automatic archiving (`archive/ticket-notes.md`).
6. **Tokens, MCP and releases**, in three parts:
    - **6a Reading:** personal token, release for Claude with requests, log, reading through MCP, switch for writing to Odoo (`archive/ticket-mcp-reading.md`).
    - **6b Writing to existing tickets:** notes, changes, restoring and subtasks through MCP (`archive/ticket-mcp-writing.md`).
    - **6c Drafts and files:** new tickets as drafts and files through MCP (`archive/ticket-mcp-drafts.md`), with notifications for new drafts (`archive/draft-notifications.md`).
7. **Customer messages and stages**, in two parts:
    - **7a In the UI:** prepare, check and send messages, stages with messages and notes (`archive/ticket-customer-messages.md`).
    - **7b Through MCP:** the same for the assistant, without sending (`archive/ticket-mcp-messages.md`).
8. **Closing tickets:** set "Erledigt" with a note or message if the user explicitly asks for it, and open it again (`archive/ticket-closing.md`). "Storniert" and "Archiv" stay excluded. Changes the decision of package 7a that closed stages are never offered.

## Non-Goals
- Changes to `datamints-coworker` or taking over its data, the workspace starts empty.
- A full copy of the Odoo tickets with synchronization in both directions.
- Subtasks below subtasks.
- Subtasks of helpdesk tickets, Odoo does not have them.

## Acceptance Criteria
Given per work package in its own plan. For the whole area:
- Ticket Forge and Ticket Access are one area.
- A project task and its subtask do not differ in the UI and in what can be done with them.
- Tickets can be created in the UI and through MCP.
- Files can be linked while a ticket is being created.
- Notes and changes, by hand and by AI prompt, are possible in the UI.

## Open Decisions

### Decided
- **One ticket object:** it starts as a local draft. Once it is created in Odoo, Odoo leads and the workspace only keeps what Odoo does not have: raw text, release, log, waiting files, previous versions. Rejected: working in Odoo only (no place for raw text and waiting files) and a full local copy (constant conflicts).
- **Personal list:** everybody has their own list with the tickets they created, released or added with the finder. Drafts are only visible to their author.
- **Subtasks:** normal tickets with a parent, one level deep. A click on a subtask only opens it for viewing. Editing, notes and the release need "Add" first. Subtasks created in the workspace by the user or their Claude are in the list at once.
- **Helpdesk tickets** are equal to project tasks, apart from the missing subtasks.
- **Creating through MCP:** Claude creates new tickets as drafts, the user creates them in Odoo in the UI. Below a released ticket Claude may create subtasks directly. A permission prompt in Claude Code can be switched off for good and would no longer be a consent.
- **Release:** a checkbox "Release for Claude", on by default, when a ticket or subtask is added, and on the page of the ticket. It is only for the Claude of the user who released the ticket. Tickets added before package 6 stay unreleased until the checkbox is used.
- **Archive:** a ticket moves to the archive after 10 days without activity in the workspace; changes in Odoo do not count. Opening the ticket page counts, and so does reading by Claude, otherwise a release could end in the middle of the work. Archiving ends the release, restoring does not bring it back. Drafts and tickets with an open customer message are never archived automatically. Automatic archiving starts with package 5b, because before that nothing counts as activity. Archiving by hand is possible from package 1 on. Automatic archiving happens when the list is opened, without a cron job: it is about a clear list, so a release may last longer than 10 days.
- **List:** no groups and filters for now, latest activity first. It shows which tickets are released for Claude (package 6).
- **Taken over from the coworker:** prompt rules, Odoo defaults for new tickets, protection against customer mails when creating, conflict check, restoring previous versions, stage logic, customer messages as drafts.
- **Formatting loss (package 5a):** Odoo stores HTML, editing uses Markdown. Before a change is written, the UI names the formatting that would be lost, e.g. colors, image sizes or lists in table cells, and only writes after a confirmation. Only fields that were really changed are written. The previous HTML is kept for a day and can be restored unchanged.
- **Notes (package 5b):** the user pastes a text, the AI words it by the note rules of the coworker, and it is posted directly. It only stops at a contradiction. Files can be attached to a written note, the upload with the note "Files added" stays. After a lost answer no note may be posted twice.
- **Changing own notes (package 5b):** changing is possible, deleting stays in Odoo. First only notes from the workspace. That worked in the real Odoo on 2026-12-30, so own notes written in Odoo can be changed too, except those with mentions or images.
- **Changes through MCP (package 6b):** Claude may change released tickets directly. Title and description are visible to the customer, so Claude shows these changes in the chat first. The server refuses if the text changed in Odoo since the last read, or if formatting would be lost and the user has not agreed. After a refusal Claude reads the ticket again, a foreign change is never overwritten.
- **Requests (package 6a):** Claude can ask for the release of a ticket, the user decides in the ticket list. A request expires after 24 hours. Before the release Claude only learns number, title and project or team.
- **Writing through MCP (package 6b):** Claude Code words the texts itself and gets the rules from a tool, the same ones the AI of the workspace uses. It can also restore previous versions and change own notes, notes and changes of the user only if the user asks for it. Notes by Claude are only marked in the workspace and only for the user, not in Odoo.
- **Drafts and files through MCP (package 6c):** Claude sees and changes all own open drafts, but neither archives nor deletes them. An outdated version is refused on both sides, for Claude and in the UI, and the last change of Claude can be taken back. Teams and projects are only found with a search term, at most 10, because their names are visible without a release. Files are sent with `curl` to an address that works once and for 10 minutes, so the token does not appear in a command; only files the user names or Claude created in the session. Drafts by Claude get the tag "Claude", only for the user. New tickets are only created as drafts, the user creates them in Odoo.
- **Coworker MCP:** replaced by the workspace since package 7b is confirmed, the server instructions no longer mention it. The user signs it off in Claude Code themselves.
- **Files:** they go to Odoo in an internal note, not visible to the customer. 10 MB per file and a fixed list of types, see `archive/ticket-files.md`.
- **Order:** MCP stays at package 6, it then only calls services that already exist.
- **MCP in production and development (package 6):** both instances have their own database, tokens and releases, but write to the same live Odoo. In Claude Code production is registered as `workspace` (scope `user`), development as `workspace-dev` (scope `local`, only switched on for work on the MCP server itself), each with its own token. Server name and instructions come from the environment, so Claude recognizes the development instance. Writing to Odoo is off by default in development, in the UI as well, and is switched on with an environment variable. Rejected: the same name for both, because Claude Code then only uses one of them and it is not visible which.
- **AI:** one API key for the team. The provider sits behind an interface and can be replaced, see `archive/ticket-ai-preparation.md`.

### Decided when the package starts
- **Tokens in the text for the AI:** AI preparation and notes send the links of a ticket to the AI with their tokens. Cleaning needs care, because the answer of the AI can be written to Odoo. Not assigned to a package yet.
- **Markdown editor:** possibly later, an editor with toolbar and preview instead of a plain text field. Not assigned to a package yet; packages 2 and 5 start with a plain field.
- **Cleaning up `state` of closed tasks:** possibly later and separate from package 8. On 2027-01-02, 691 tasks in a stage "Erledigt" still had the `state` "In Bearbeitung" in Odoo. Extent and way are open. It would change many tasks in the live Odoo, so it needs its own question round and approval.
    - Side effects, only assumed so far: the new `state` could notify followers or create the next task of a recurring one. Check this with a single test task first.
    - New cases: as long as only the stage is set, more tasks are added. A single cleanup only lasts if the workspace sets `state` as well from then on, and whoever closes a task directly in Odoo still has to set it themselves.
- **Paste from the clipboard:** HTML and images, a package of its own after package 3.

## Checklist
- [x] 1. Finder and list
- [x] 2. Drafts
- [x] 3. Files
- [x] 4. AI preparation
- [x] 5a. Editing
- [x] 5b. Notes and automatic archiving
- [x] 6a. Tokens, releases and reading through MCP
- [x] 6b. Writing to existing tickets through MCP
- [x] 6c. Drafts and files through MCP
- [x] 7a. Customer messages and stages in the UI
- [x] 7b. Customer messages and stages through MCP
- [x] 8. Closing tickets
