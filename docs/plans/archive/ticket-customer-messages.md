# Customer Messages and Stages (Package 7a)

Status: approved by the user on 2027-01-01.

## Context & Goal
First part of the seventh work package of the ticket area, see `tickets.md` for the decisions that apply to all packages. The user prepares a message to the customer on a ticket of their own list, with or without the AI, checks it as a draft and sends it. The AI also proposes the next stage of the ticket, with a message and with an internal note. The stage only changes when the user sends. Package 7b brings the same to MCP.

Taken over from the coworker: one draft per ticket, the rules for the text, the allowed formatting, recipients as Odoo determines them, the check right before sending, linking existing attachments, the stage names and completion values, all open stages if a team or project has none of the known ones. Changed: the AI of the workspace writes the draft, subtasks can have messages too, files can be uploaded to the draft, files of internal notes are marked, a lost answer cannot lead to a second message, an outdated draft is refused instead of overwritten, name and greeting follow the logged-in user, and stages that send a mail are never used. Left out: moving the ticket to "In Bearbeitung" when something is written without the user seeing it.

## Non-Goals
- MCP tools for messages and stages, the notification for new message drafts, and taking back a change of the assistant. That is package 7b.
- Sending by the AI or by MCP. That stays impossible in 7b as well.
- Changing the stage on its own, without a message or note. That stays in Odoo.
- Choosing recipients. Followers are changed in Odoo.
- A warning if a new message arrived after the draft was written. The user decided against it, knowing that answers can cross.
- More than one draft per user and ticket, sending later, editing or deleting sent messages.
- An own greeting per user in the settings.
- Changing the stage of the parent task.
- Renaming the existing UI texts and classes that name Claude. That is a small package of its own after 7b.

## Acceptance Criteria
Confirmed by the user on 2027-01-01:

- **K1:** Nothing reaches the customer without the confirmation of the user in the dialog.
- **K2:** Before sending, the user sees exactly the recipients, text, attachments and stage.
- **K3:** No message is sent twice, and no text is lost after an error.
- **K4:** A failed stage change does not undo the sending, and it is shown.
- **K5:** Everything can be used at 375 px, at 1200 px and with the keyboard. Lint and tests pass.
- **K6:** The user confirms the flow in the real Odoo.

Tests run without a real Odoo and a real AI, as in every package.

## Flow

### Customer message
1. "New message" on the ticket page opens the dialog known from notes: text, AI checkbox (on), optional instruction.
2. The AI words the message and proposes a stage. The result is stored as a draft in the workspace. Without the checkbox the text is stored as it is. Nothing is written to Odoo, and no stage changes.
3. If the AI finds a contradiction, no draft is created. The dialog shows it, and the user applies the version of the AI or goes back to their text, as with notes.
4. The draft is shown on the ticket page like in the coworker: text and live preview side by side, below them recipients and attachments, then the stage, "Save", "Improve …", "Discard" and "Send …". "New message" is hidden as long as there is a draft. "Improve …" shows a comparison before it replaces the text.
5. "Send …" saves and opens the confirmation with preview, recipients, attachments and stage. The proposal of the AI is preselected.
6. "Send" checks the version of the draft, recipients, attachments and the current stage against what the dialog showed. If something differs, nothing is sent, and the dialog shows the new state for a new confirmation.
7. New files are uploaded to Odoo, the message is sent, then the stage changes. If an upload fails, nothing is sent.

### Internal note
1. "Post" lets the AI word the note and propose a stage.
2. If it proposes no change, the note is posted directly, as today.
3. Otherwise the dialog stays open and shows the finished note and the new stage with a hint. The user can change or keep the stage. The second "Post" sends both.
4. Without the AI the note is posted as today, and the stage stays. Changing an existing note never changes the stage.

This changes K2 of package 5b (one click is always enough). The user agreed, because the stage has to be visible before it changes.

## Stages

| Choice | Found by | Completion |
| --- | --- | --- |
| Unchanged (shows the name of the current stage) | – | stays |
| "In Bearbeitung" | name | at least 10 % |
| "Zur Abnahme" | name | at least 90 % |
| "Warten auf Kundeninfo" | name | stays |
| Any other open stage | only if both "Zur Abnahme" and "Warten auf Kundeninfo" are missing | stays |

- Names are compared without case and emojis, only among the stages of the team or project. The completion is never lowered.
- **Closed stages** (folded, or named "Erledigt", "Storniert" or "Archiv") are never offered, and a ticket in one of them gets no choice at all.
- **Stages that send a mail** are never offered or set. The server checks this for each stage instead of relying on the name: by the information of the user only "Neu" sends one today, but that is a setting in Odoo.
- **Proposals of the AI** are only `unchanged`, `in_progress`, `acceptance` or `waiting`. The server drops a proposal the ticket cannot follow. "In Bearbeitung" is only proposed from earlier stages, "Zur Abnahme" and "Warten auf Kundeninfo", so a later stage is not set back. The user may choose it from any open stage. If the AI is unsure, it proposes nothing.
- **The stage changed in Odoo meanwhile:** for a message the check before sending catches it. For a note the stage stays, and a hint says so.
- **Subtasks** only change their own stage.

## Rules for the Text
`backend/prompts/rules/message.md` takes over the rules of the coworker, so 7b can use the same file.

- **Internal information:** the AI gets everything, including the internal description and notes, clearly marked as internal. It must not pass anything of that on. Only the rules protect this, so the user checks every draft. A contradiction with internal information is only shown in the dialog, never in the draft.
- **Greeting:** name of the logged-in user. The form of the name and "du" or "Sie" follow their earlier messages in the ticket. If only a colleague has written, "du" or "Sie" follows them, with the full own name. Without earlier messages: "Sie" and the full name.
- **Formatting:** paragraphs, line breaks, lists, bold, italic and links. Everything else is refused when the draft is saved, also in an answer of the AI, with a message naming it. The text stays in the field.

## Attachments
- Files that are already on the ticket are chosen with a checkbox and only linked, not copied. Files of internal notes have the mark "Internal note", on the draft and in the send dialog.
- New files are uploaded to the draft and stay in the workspace until sending. Discarding the draft deletes them. Limits and types are those of the existing files.
- Chosen and new files together count towards a warning above 3 MB, on the draft and in the send dialog. Sending stays possible.

## Recipients
- Followers of the ticket who are subscribed to "Discussions", without the sender, with name, email address and whether they get an email or an Odoo notification. Somebody without an email address is marked.
- Next to them are a link to the ticket in Odoo and "Reload". Without recipients sending is not possible.

## Lost Answers
Sending works like notes: each message has a random Message-Id before it is sent, and the row is locked while it changes. If Odoo does not confirm, the draft is `unclear` and locked. "Check again" asks Odoo for the Message-Id:

- **Found:** the message counts as sent, and the stage is still changed.
- **Not found**, and Odoo can no longer be working on it: the draft can be edited again. Sending needs a new confirmation. Nothing is sent again by itself.

The chosen stage is stored with the message or note until it was tried once. It therefore also survives a lost answer. A failed change is not repeated, the user gets a hint with a link to Odoo.

## Architecture
| Unit | Purpose |
| --- | --- |
| `Service/Ticket/Message/CustomerMessages` | Creates, changes, reads and discards the draft, checks its version |
| `Service/Ticket/Message/CustomerMessageSender` | Checks the confirmed state, uploads files, sends at most once, changes the stage |
| `Service/Ticket/Message/CustomerMessageAssistant`, `CustomerMessagePrompt` | Ask the AI, store nothing |
| `Service/Ticket/Message/MessageFormat` | Names formatting that is not allowed |
| `Service/Ticket/Message/OdooRecipientReader` | Reads the recipients |
| `Service/Ticket/Stage/OdooStageReader` | Reads the current stage, the stages of the team or project and the completion |
| `Service/Ticket/Stage/StageChoice` | Decides which stages are offered and whether a proposal is possible, without Odoo |
| `Service/Ticket/Stage/StageChanger` | Writes stage and completion, turns a failure into a hint |
| `OdooNoteWriter` | Also posts the customer message. The visibility is a required argument without a default, so a note cannot become a message by accident |

`TicketNotePoster` already has the logic for sending at most once. What both need is taken out of it into a shared class, if that works without changing the behaviour of notes; its tests have to stay unchanged. Rejected: one table and one class for notes and messages, because then a single wrong value would send an internal note to the customer.

In the frontend the module `CustomerMessage` holds dialog, draft and send dialog, on top of `TicketInput`. New components: `EmailPreview` and `RecipientList` from the coworker, adapted to the rules here. The stage is a `Segmented`, or a list of `Choice` for many stages.

## Data Model
| Table | Change |
| --- | --- |
| `customer_message` (new) | `user`, `ticket`, `text` (Markdown), `version`, `attachment_ids` (chosen files in Odoo), `proposed_stage`, `target_stage_id`, `state` (`draft`, `sending`, `unclear`, `sent`), `message_key`, `sending_started_at`, `odoo_message_id`, `created_at`, `sent_at` |
| `ticket_file` | `customer_message`, for new files of a draft |
| `ticket_note` | `target_stage_id`, until the change was tried |

At most one row per user and ticket is not `sent`. The service guarantees this behind a lock on the list entry, because MariaDB has no partial unique index. After sending the text is emptied, as with notes.

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `POST /api/tickets/{type}/{id}/customer-message/suggestion` | Text and proposed stage by the AI, stores nothing |
| `GET /api/tickets/{type}/{id}/customer-message` | The own draft, or nothing |
| `POST /api/tickets/{type}/{id}/customer-message` | Creates the draft |
| `PUT /api/customer-messages/{id}` | Text and chosen attachments, needs `version` |
| `DELETE /api/customer-messages/{id}` | Discards the draft with its files, needs `version` |
| `POST /api/customer-messages/preview` | The text as the customer gets it, and formatting that is not allowed |
| `POST /api/customer-messages/{id}/files` | Adds a file |
| `GET /api/customer-messages/{id}/sending` | What the send dialog shows: preview, recipients, attachments, stages |
| `POST /api/customer-messages/{id}/sending` | Sends. Needs the `state` of the send dialog, a hash over version, recipients, attachments, files and stages the user saw, and the chosen stage |
| `POST /api/customer-messages/{id}/check` | Asks Odoo after a lost answer |
| `POST /api/tickets/{type}/{id}/notes/suggestion` | Additionally returns the proposed stage and the choices |
| `POST /api/ticket-notes/{note}/posting` | Additionally takes the chosen and the current stage, returns a hint if the change failed |

New errors:

| Code | Meaning |
| --- | --- |
| `message_outdated` | The draft was changed elsewhere (409). "Keep my text" and "Load new version", as with ticket drafts |
| `message_exists` | The ticket already has an own draft (409) |
| `message_format` | Names the formatting that is not allowed (422) |
| `message_changed` | Recipients, attachments or stage differ from the confirmed state (409), the dialog loads them again |
| `message_without_recipients` | Nobody would get the message (422) |
| `message_locked` | The message may already be sent (409) |
| `message_unclear` | Odoo did not confirm the message (502) |
| `message_rejected` | Odoo refused the message, nothing was sent (422) |

## Pages
| Path | Content |
| --- | --- |
| `/tickets/:type/:id` | "New message" next to "New note", the draft above the conversation |
| `/tickets` | Tag "Message draft" on a ticket with an open message, "Message unclear" if it is not confirmed |
| `/components` | `EmailPreview`, `RecipientList` |

- Messages are possible on active tickets of the own list: helpdesk tickets, tasks and subtasks.
- Tickets with an open message are not archived automatically. By hand it is possible; the draft then stays, read-only, until the ticket is restored.

## Odoo Calls
There is no test instance. Approving this plan approves these calls by the application:

- `search_read` on `mail.followers`, `res.partner`, `res.users`, `mail.message.subtype`: the recipients
- `search_read` on `helpdesk.stage`, `project.task.type`: the stages
- `search_read` on `ir.attachment`, `mail.message`: attachments, and the message after a lost answer
- `create` on `ir.attachment`: new files, only when sending
- `message_post` on `helpdesk.ticket`, `project.task`: the message, only after the confirmation
- `write` of `stage_id` and `completion_percentage` on `helpdesk.ticket`, `project.task`

**Claude Code itself** reads once from the live Odoo before the implementation, for the first two points below, with the key from `backend/.env.local`. It never writes or sends there. The user does the real run with `ODOO_WRITING_ENABLED=1`.

## Real Run
| Ticket | Purpose |
| --- | --- |
| Task 7486 | Message with a second test recipient, chosen and new file, stage |
| Subtask 7491 | Message from a subtask, the stage of the parent stays |
| Helpdesk ticket 5335 | Message, "Zur Abnahme", back to "In Bearbeitung" with a note, `email_cc` |

Before each sending the user checks in the dialog that only test recipients are listed.

## Open Decisions

### Checked in Odoo on 2027-01-01 (reading only)
- **Fields that make a stage contact the customer:** `template_id` (helpdesk), `mail_template_id` and `rating_template_id` (project), and `sms_template_id` (both), which the coworker did not consider. At the moment only "Neu / Warte auf Support" has one. Every one of them excludes the stage.
- **Rights:** every internal user may read `mail.followers`, `mail.message.subtype`, `res.partner`, `res.users` and the stages. `ir.model.data` is only for users who manage access rights, so the way of the coworker would fail for colleagues. "Discussions" is found instead as the only subtype without a model that is not internal and is subscribed by default.
- **"Erledigt" is not folded everywhere**, e.g. in the project of 7486. "Erledigt", "Storniert" and "Archiv" therefore count as closed by their name as well.
- **Test tickets:** 7486 and 7491 have one recipient besides the user, 5335 has one. The project has neither "Zur Abnahme" nor "Warten auf Kundeninfo", the team of 5335 has both. `email_cc` of 5335 is empty.

### To be checked in the real run
- **`email_cc` of helpdesk tickets:** the coworker never proved that Odoo does not send messages there. The user enters an own address in 5335. If it gets a mail, K2 is not met until the dialog shows these addresses too.
- **The sender becomes a follower:** Odoo may subscribe whoever posts a message. That is no problem for sending, but worth knowing.

### Decided
- **Two parts**, 7a in the UI and 7b through MCP. 7b only calls services that exist by then.
- **Messages are drafts, notes are not:** a note can be changed afterwards, a mail to the customer cannot be taken back.
- **The stage is part of sending**, never a step of its own, and there is no additional checkbox. Rejected: changing it automatically and offering "Undo", because the user would only see it afterwards.
- **The AI gets internal information.** Recommended was to leave it out, so nothing could leak. The user chose the full context, so that contradictions with internal notes are found.
- **The version of the draft** already exists in 7a, because the UI can be open twice, and 7b needs it.
- **Sending compares what the user saw**, not only the version, because recipients, attachments and stage live in Odoo.

- **Layout like the coworker** (after the real run): the first version showed recipients and stage only in the send dialog and the preview behind a switch. The user wants the proven layout, only additions with a reason of their own stay. A stage chosen on the draft counts until the page is left, then the proposal of the AI counts again.

### Package 7b
Collected in the question round, planned in detail when 7b starts:

- The assistant creates and changes the draft and proposes a stage, and never sends. An outdated version is refused on both sides, and its last change can be taken back.
- For a note it asks in the chat before the stage changes.
- Browser notification for new message drafts, not for changes.
- After the user has confirmed 7b, the server instructions no longer refer to the server "coworker". The user signs it off themselves.

## Checklist
- [x] 1. Check fields and rights in Odoo (reading only), record the result here
- [x] 2. Stages: reader, choices, changer, with unit tests
- [x] 3. Data model: entity `CustomerMessage`, migration, repository, state and version
- [x] 4. Draft: create, read, change, discard, format check, files, with functional tests
- [x] 5. AI: rules, prompt, suggestion with stage, with tests
- [x] 6. Recipients and the data of the send dialog
- [x] 7. Sending at most once, check after a lost answer, stage afterwards, with tests for every error
- [x] 8. Notes: proposed stage in the suggestion, stage when posting
- [x] 9. Ticket list and archiving consider open messages
- [x] 10. Components `EmailPreview` and `RecipientList` with `/components` and `docs/design/components.md`
- [x] 11. Ticket page: "New message", draft, improving with comparison, attachments, conflict
- [x] 12. Send dialog: preview, recipients, attachments, stage, changed state, unclear message
- [x] 13. Note dialog: second step if the stage changes
- [x] 14. Browser check at 375 px and 1200 px and with the keyboard, against the fake Odoo
- [x] 15. Real run by the user with 7486, 7491 and 5335
- [x] 16. Follow the layout of the coworker for draft and send dialog
- [x] 17. Move this plan to the archive, update `tickets.md`, suggest guide entries
