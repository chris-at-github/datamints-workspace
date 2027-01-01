# Ticket MCP: Customer Messages and Stages (Package 7b)

Status: approved by the user on 2027-01-01.

## Context & Goal
Second part of the seventh work package of the ticket area, see `tickets.md` for the decisions that apply to all packages and `archive/ticket-customer-messages.md` for 7a. The assistant prepares the message to the customer as a draft in the workspace and proposes the next stage. The user checks and sends it in the workspace. With an internal note the assistant can change the stage after the user agreed in the chat. Afterwards nothing needs the server "coworker" anymore.

Taken over from the coworker: one draft per ticket, its rules, existing attachments by id, a proposed stage. Changed: an open draft is never overwritten without its version, subtasks can have messages, new files go directly to the draft, the last change can be taken back, and a stage changes with a note only if it was passed explicitly. Left out: moving a ticket to "In Bearbeitung" whenever something is written.

## Non-Goals
- Sending or discarding a message through MCP.
- Changing a stage without a note, or while a draft is created or changed.
- Removing new files from a draft through MCP.
- Changing recipients. The assistant sees their names, never their email addresses.
- Notifications when a draft changes, and live updates of a draft that is already shown.
- More than one step back.
- Renaming existing UI texts and classes that name Claude. That is the small package after this one.

## Acceptance Criteria
Confirmed by the user on 2027-01-01:

- **K1:** No message can be sent through MCP, and a draft changes no stage.
- **K2:** The assistant only reaches released tickets and only the drafts of its user.
- **K3:** No text is lost when both edit at the same time, and the last change of the assistant can be taken back.
- **K4:** A lost answer leads to no second draft and no second note.
- **K5:** A note only changes the stage if a stage was passed explicitly. A failed change is reported.
- **K6:** Every new draft is reported exactly once.
- **K7:** Lint and tests pass, and the user confirms the flow in the real Odoo.

Tests run without a real Odoo and a real AI, as in every package.

## Tools
| Tool | Purpose |
| --- | --- |
| `read_customer_message` (new) | The open draft with version, state, chosen attachments, new files, proposed stage and whether the user wrote or edited it. Also the stages that can be proposed, the sender and the names of the recipients. Without a draft it returns the rest |
| `create_customer_message` (new) | Text, optional attachment ids and proposed stage. Returns id, version and the link to the ticket page |
| `change_customer_message` (new) | Needs the version. Changes text, attachments and proposed stage in one step; what is left out stays. Returns the new version |
| `prepare_upload` | Additionally for the open message draft of a released ticket |
| `post_note` | Additionally takes `stage` and `seenStage`, both ids from `read_ticket`. Returns the stage the ticket has afterwards, and a hint if it is not the chosen one |
| `read_ticket` | Additionally names the id of the current stage, the stages a note can set, which attachments are from internal notes, and whether there is an open message draft |
| `get_writing_rules` | Additionally for `message`; `note` gets the rules for stages |

All need a release. The text of a message is passed as a whole, not as passages: messages are short, and the version already protects the text of the user.

## Rules for the Assistant
In the server instructions and the writing rules, because the server cannot enforce them:

- It writes the draft directly, without showing the text in the chat first. It then gives the user the link and says that only they can send.
- It changes a draft the user wrote or edited only if the user asks for it.
- It settles contradictions with the ticket or internal information in the chat before it writes. Nothing internal goes into the message.
- It attaches files of internal notes only if the user names them, and uploads only files the user named or it created in the session.
- It points out missing recipients.
- **Stage with a note:** if the user asks for a stage, that is the consent. If the idea is its own, it asks first. By itself it only suggests "In Bearbeitung", "Zur Abnahme" and "Warten auf Kundeninfo". It sets another stage only if the user names it and `read_ticket` offers it.

`prompts/rules/message.md` and `prompts/rules/stage.md` stay the only source for both the AI of the workspace and the assistant. `prompts/claude/message.md` explains what their terms mean for the assistant, as for notes and drafts.

## Behaviour

### Draft
- **Attachments** have to be on the ticket. One of an internal note is refused with `attachment_internal` until the call says `acceptInternalAttachments`, like the loss of formatting. This makes an oversight less likely, it is no proof of consent.
- **A proposed stage** the ticket cannot follow is refused, and the error names the possible ones. `unchanged` clears the proposal. Possible are only the three known stages, as for the AI in 7a.
- **Format** is checked as in the UI, with the error `message_format`.
- **Links:** tokens the assistant did not get to see are only put back from the draft itself and from texts the customer can see. The service for notes also uses internal texts. Here that could give the customer access to an internal file, so such a link is refused.
- **Repeated call:** the same text, attachments and stage for the same ticket within an hour are the same draft, also if the user has changed or sent it since. The answer contains its current state. With other content an open draft leads to `message_exists`.
- **Repeated change:** if it is already there, it is accepted with the old version.
- **While the message is being sent or is unclear** it can be read, but not changed.

### Taking back
"Undo" on the draft restores text, chosen attachments and proposed stage from before the last change of the assistant. New files stay, they can be removed one by one. If the user has edited since, the page asks before that is lost. A created draft has nothing to take back, it can be discarded. Sending deletes the previous text, like the text itself.

### Note with a stage
1. Before a new note is posted, the server checks that the ticket can go to the stage. If not, nothing is written (`stage_unavailable`).
2. The note is posted at most once, then the stage changes, with the existing logic of 7a.
3. If the ticket is no longer in `seenStage`, the note is posted, the stage stays and the answer says so.
4. The same note with another stage is refused (`stage_differs`), as with other files. Otherwise the answer would suggest a change that never happened.
5. After a repeated call the answer names the stage Odoo has now, because a failed change is not tried again.

`stage` without `seenStage` is refused (`change_incomplete`).

## Architecture
| Unit | Purpose |
| --- | --- |
| `src/Mcp/CustomerMessageTools` | The three new tools |
| `Service/Ticket/Assistant/AssistantMessages` | Creates a draft at most once, checks attachments and stage, on top of `CustomerMessages` |
| `CustomerMessages` | Stays the only class that stores a draft; also keeps and restores the previous state |
| `FileUploads` | Also issues addresses for a message draft and hands the file to `TicketFiles::addToCustomerMessage` |
| `ClaudeNotes`, `TicketNotePoster` | Pass the stage on |
| `TicketMarkdownWriter` | Writes stages, internal attachments and the hint about a draft |
| `NotificationReader` | Also returns new messages |

The new service is in a neutral folder. The existing classes in `Service/Ticket/Claude` move there with the renaming package. No tool gets access to `CustomerMessageSender`; a test checks the list of tools, so a sending one cannot be added unnoticed.

## Data Model
| Table | Change |
| --- | --- |
| `customer_message` | `assistant_hash`, of the call that created it, finds a repeated call |
| `customer_message` | `assistant_version`, the version after the last write of the assistant. If it differs from `version`, the user has edited since |
| `customer_message` | `previous_state`: text, attachment ids and proposed stage before the last change of the assistant |
| `file_upload` | `customer_message`, next to `draft` and `ticket` |
| `ticket_note` | `assistant_stage_id`, recognizes a repeated call with another stage |

## Endpoints
| Endpoint | Change |
| --- | --- |
| `GET /api/tickets/{type}/{id}/customer-message` | Additionally whether a change can be undone, and whether that loses own edits |
| `DELETE /api/customer-messages/{id}/assistant-change` | New: takes the last change back. Needs `version`, and `discardChanges` if the user has edited since |
| `GET /api/notifications` | Additionally `messages`: id, type and id of the ticket, and its title. All the assistant created in the last 24 hours, also sent ones |

New errors for the assistant, each with a hint: `attachment_internal`, `attachment_not_found` (exists), `stage_unavailable` (exists), `stage_differs`. The codes of 7a for messages get hints as well.

## Pages
The layout stays as it is after 7a. Added are:

| Path | Content |
| --- | --- |
| `/tickets/:type/:id` | A new draft of the assistant appears without a reload. If the dialog "New message" is open, it stays open and keeps its text |
| `/tickets/:type/:id` | "Undo" on the draft after a change of the assistant |
| `/tickets/:type/:id` | "Claude activity" with the names of the new actions and errors |
| `/tickets` | The list updates when a new draft arrives and shows the existing tag "Message draft" |
| everywhere | Browser notification "New message draft" with the title of the ticket, a click opens the ticket page. The text next to "Enable notifications" stays as it is |

## Odoo Calls
There is no test instance. Approving this plan approves these calls by the application, all of them already exist:

- `search_read` for ticket, attachments, stages and recipients
- `message_post` on `helpdesk.ticket` and `project.task`: only the internal note
- `write` of `stage_id` and `completion_percentage`: only after a note with a stage

Drafts stay in the workspace, so they also work with writing to Odoo switched off. `read_ticket` needs two more requests for the stages.

Claude Code tests only against the fake Odoo. The user does the real run with `ODOO_WRITING_ENABLED=1`.

## Real Run
| Ticket | Purpose |
| --- | --- |
| Task 7486 | Draft with an existing and a new file, change while the page is open, "Undo", sending by the user. Note with a stage the user names, because the project has no known one for the handover |
| Subtask 7491 | Draft on a subtask, the stage of the parent stays |
| Helpdesk ticket 5335 | Draft with "Zur Abnahme", sent by the user, then a note back to "In Bearbeitung" after asking in the chat |

The user confirmed the run on 2027-01-01. The log of the tools shows the draft in 7491, which the user sent, and two notes with a stage in 7486. "Undo" and a proposed "Zur Abnahme" do not appear in it.

Before each sending the user checks that only test recipients are listed.

## Open Decisions

### Decided in the question round on 2027-01-01
- The draft is written directly, and only changed on request once the user has edited it.
- The assistant cannot discard a draft: that cannot be taken back.
- Existing and new files; files of internal notes only if the user names them.
- "Undo" covers text, attachments and stage, without new files.
- Names of the recipients, no addresses. If Odoo has an email address as the name, it is replaced by "unnamed".
- A request of the user counts as consent to the stage. The server cannot check this.
- List and ticket page show a new draft without a reload.

### Decided in this plan
- **Ids for the stage of a note, names for the proposal of a draft:** a note can set every stage the workspace offers for the ticket, and only an id is unambiguous. As in 7a these are the known ones, or all open ones if the team or project has no stage for the handover. A draft only stores one of the three known stages, as in 7a.
- **`seenStage` is required:** without it a stage that a colleague has just set would be overwritten.
- **A flag for internal attachments** in addition to the rule, because a file that was sent cannot be taken back.
- **Previous state in one JSON column,** as for ticket drafts. Rejected: a history, a message is short-lived.
- **New files do not raise the version,** as today. Sending compares them anyway.

### After the user has confirmed 7b
- The server instructions no longer mention the server "coworker". Until then they say that messages and stages belong to this server. The user signs the coworker off themselves.

## Checklist

### 1. Draft
- [x] Add the columns of `customer_message` with a migration; keep and restore the previous state in `CustomerMessages`, delete it when sent
- [x] Endpoint for taking back; functional tests: after a change, after own edits, outdated, locked, nothing to undo, two users
- [x] `AssistantMessages` with create, read and change; functional tests for attachments, stage, links and recipients without a name

### 2. Tools
- [x] `CustomerMessageTools`; functional tests: released and not, archived, foreign draft, repeated, two calls at once, sent or discarded meanwhile, outdated, forbidden format, writing switched off
- [x] Test the list of tools, and that a draft leads to no writing call to Odoo
- [x] `prepare_upload` for a message with a migration; tests: release ended, message sent or discarded meanwhile, too many files
- [x] `read_ticket`: stages, internal attachments, hint about the draft, with tests

### 3. Note with a stage
- [x] `post_note` with `stage` and `seenStage`, `assistant_stage_id` with a migration
- [x] Functional tests: changed, unavailable, changed meanwhile, refused by Odoo, lost answer, repeated, other stage, without a stage

### 4. Rules
- [x] `message` in `get_writing_rules`, stages in the rules for notes; test that the prompts of the AI are unchanged
- [x] Update the server instructions and the hints for errors

### 5. UI
- [x] `messages` in `GET /api/notifications`, with functional tests
- [x] Notification, list and ticket page; tests: new, already there, several polls, click, open dialog keeps its text
- [x] "Undo" on the draft and the new entries in "Claude activity", with tests

### 6. Completion
- [x] Browser check at 375 px and 1200 px and with the keyboard, against the fake Odoo
- [x] Update `docs/design/components.md` if needed
- [x] Lint, tests and build
- [x] Real run by the user with 7486, 7491 and 5335
- [x] After the confirmation: remove the coworker from the server instructions
- [x] Update `tickets.md`, move this plan to the archive, suggest guide entries
