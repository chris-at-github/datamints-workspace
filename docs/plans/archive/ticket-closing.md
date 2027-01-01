# Closing Tickets (Package 8)

Status: approved and confirmed by the user in the real Odoo on 2027-01-02. Changed before the approval: no checkbox, the AI proposes closing like every other stage.

## Context & Goal
Eighth work package of the ticket area, see `tickets.md` for the decisions that apply to all packages. Since package 7a closed stages are never offered, so a finished ticket has to be closed in Odoo. Afterwards the user can set "Erledigt" together with an internal note or when sending a message, and the assistant can do it with a note if the user explicitly asks for it. A ticket closed by mistake can be reopened the same way.

Changed decisions:
- 7a: "Closed stages are never offered, and a ticket in one of them gets no choice at all." It now applies to "Storniert", "Archiv" and other folded stages only.
- 7a: the AI proposes two more changes, closing and reopening.
- 7b: the rule that a note can set every stage the workspace offers stays, but "Erledigt" gets its own line and rule.

The coworker has no model for this: it never sets or leaves a closed stage.

## Non-Goals
- "Storniert", "Archiv" or any other folded stage.
- Closing without a note or message, or several tickets at once.
- Closing subtasks together with their parent.
- Closing as an idea of the assistant, also not in its message drafts.
- Closing without the AI: as with every other stage, a note posted without it changes no stage. When sending a message the user can always choose.
- Archiving a closed ticket in the workspace at once. The release stays as well.
- Lowering the completion when a ticket is reopened.
- The field `state` of tasks, neither when closing nor when reopening. Cleaning it up is a possible later topic, see `tickets.md`.
- Relaxing the rule that changes of title and description need an OK in the chat.

## Acceptance Criteria
Confirmed by the user on 2027-01-01:

- **K1:** If the user explicitly asks for it, the assistant sets a ticket to "Erledigt" with a note.
- **K2:** Without that request it neither proposes nor sets "Erledigt".
- **K3:** "Storniert", "Archiv" and stages that send the customer a mail or SMS cannot be chosen anywhere.
- **K4:** If a colleague has changed the stage meanwhile, it stays, and the user gets a hint.

As in every package: lint and tests pass without a real Odoo and a real AI, and the user confirms the flow in the real Odoo.

K2 is about the assistant, not about the AI of the UI: there the user sees the proposal and can change it before anything happens. The server cannot check whether the user asked the assistant, so K2 rests on its rules. In message drafts of the assistant the server does not accept "Erledigt".

## Stages
| From | Offered in addition | Completion |
| --- | --- | --- |
| Any open stage | "Erledigt" | 100 % |
| "Erledigt" | only "In Bearbeitung" | stays |
| "Storniert", "Archiv", other folded stages | nothing, as today | – |

- "Erledigt" is found by its name like the known stages, without case and emojis, and only among the stages of the team or project. It may be folded.
- Without such a stage, or if it contacts the customer, closing is not offered. The same applies to "In Bearbeitung" and reopening.
- The AI of the UI can propose "Erledigt" from every open stage, and "In Bearbeitung" from "Erledigt".

## Proposals of the AI
The AI recognizes from the text and the instruction that the ticket is done or has to be opened again:

- `done`: the author says that the ticket is finished or can be closed. A finished implementation the customer still has to test is `acceptance`, not `done`. A finished part is `unchanged`.
- `in_progress` in a closed ticket: the author says that the work continues or the ticket has to be opened again. A mere addition is `unchanged`.
- If the AI is not sure, it proposes nothing, as today.

These rules are in a file of their own, used by the prompts for notes and messages. `rules/stage.md` is also part of the rules for the assistant, which must not get them.

## UI
The flow of 7a stays, there is no new control:

| Place | Behavior |
| --- | --- |
| "New note" | If the AI proposes closing or reopening, the dialog stops, shows the finished note and the new stage with the hint "Proposed by the AI.". The user can change or keep the stage, the second "Post" sends both. Otherwise the note is posted directly |
| Message draft and "Send …" | The proposal is preselected, the user can change it. "Erledigt" can also be chosen without a proposal; in a closed ticket "In Bearbeitung" |
| Both | If "Erledigt" is chosen and subtasks are open: hint "2 subtasks are still open." Closing stays possible |

With "Erledigt" a helpdesk ticket can have five options. `StageChoice` then shows its list instead of tiles, as it already does today for projects with many stages.

## API
| Endpoint | Change |
| --- | --- |
| Suggestion for a note | `stage` can propose closing and reopening. Additionally the number of open subtasks and which option closes the ticket |
| `GET /api/customer-messages/{id}/sending` | The same two additions |
| Suggestion for a message, message draft | `proposedStage` can be `done` |
| `POST` of a note, sending of a message | No change, they already take a stage and check it on the server |

The subtasks are only read for a project task that can be closed, and for a note only if the AI proposes a stage. If that fails, the hint is missing and nothing else.

## Tools
| Tool | Change |
| --- | --- |
| `read_ticket` | Own line, separate from the other stages: "Stage to close the ticket, only if the user explicitly asks for it: 1870 Erledigt". In a closed ticket the line names the stage to reopen it |
| `post_note` | Accepts this stage, no new parameter |
| `create_customer_message`, `change_customer_message` | No change, `done` is refused as a stage |
| `get_writing_rules` for `note` | Section for closing and reopening: only if the user says so, never as an own idea. If subtasks are open, name them and ask in the chat first; `read_ticket` lists them with their stage |

The server instructions get half a sentence, that closing needs an explicit request.

## Odoo Calls
There is no test instance. Approving this plan approves these calls by the application:

- `search_read` for ticket, stages and subtasks, as today, and for the stages of the subtasks (`project.task.type`)
- `message_post` for the note, as today
- `write` of `stage_id` and `completion_percentage`, now also with "Erledigt" and 100

The field `state` of a task is not written.

## Real Run
| Ticket | Purpose |
| --- | --- |
| Subtask 7491 | Close by the assistant on request, reopen on request. Then a note by the assistant without that request, the stage stays |
| Task 7486 | While 7491 is open: ask the assistant to close it, it has to ask back. Then a note like "Alles fertig, Ticket kann zu" in the UI: the dialog stops with "Erledigt" and the hint. Reopen with a note as well |
| Helpdesk ticket 5335 | "Erledigt" when sending a message, sent by the user |

Before sending the user checks that only test recipients are listed.

Result on 2027-01-02:
- Closed by the assistant on request in 7481, reopened on request in 7491. A note without a stage left 7491 in "Erledigt".
- The assistant asked back before closing 7486 because of 7491, and the user declined.
- Closed by the user when sending a message, in 7491 and 7486.
- Not run with the real Odoo: closing and reopening with a note in the UI, and a helpdesk ticket. Both are covered by functional tests, the dialog also by the browser check.

## Open Decisions

### Decided in the question round on 2027-01-01
- The user can set "Erledigt" as well, with a note and when sending a message.
- Closing sets the completion to 100 %, reopening does not lower it.
- Open subtasks are a hint, not a barrier. The assistant asks in the chat first.
- Only "Erledigt" can be reopened, and only to "In Bearbeitung".
- A closed ticket stays in the list until the automatic archiving after 10 days without activity.

### Changed by the user on 2027-01-02
- **No checkbox "Close ticket".** The AI recognizes it from the text and the dialog stops, as for the other stages in 7a.
- **For the assistant the question in the chat is enough.** The flag `acceptOpenSubtasks` of the first draft is dropped, open subtasks are only covered by the rule.
- **The field `state` of tasks stays as it is,** the stage is enough for now. Known drawback: Odoo keeps counting such a task as in progress wherever it looks at `state` instead of the stage.

### Decided in this plan
- **`done` becomes a `KnownStage`,** because the AI can propose it now. The assistant gets its own list without it, for its message drafts and their tools.
- **Separate rules for closing,** so they do not reach the assistant through `rules/stage.md`.
- **A subtask is open** if its stage is neither folded nor named "Erledigt", "Storniert" or "Archiv". It can belong to another project, so its stage is read by id.

### Checked in Odoo on 2027-01-02 (reading only, in a side chat the user agreed to)
- **Mail when closing:** none. No readable stage with "Erledigt" in its name has a mail, rating or SMS template: one shared stage for the helpdesk, about 130 in projects, some of them not folded. K3 therefore excludes closing nowhere today. The automations for both models do not name "Erledigt"; their actions were not read.
- **Field `state` of tasks:** exists and can be written (`1_done`, `01_in_progress`). Odoo does not seem to set it reliably with the stage: of the tasks in a stage "Erledigt" 691 are `01_in_progress`, 206 `1_done`, 5 `1_canceled` and 1 `03_approved`. Helpdesk tickets have no such field.
- **"Erledigt / Live"** is the name of a stage in one project. It is not found by the exact name, so closing is not offered there.

## Checklist

### 0. Preparation
- [x] Merge 7b into `main` on request, then create `feature/ticket-closing`
- [x] Check mail templates and the field `state` in Odoo, reading only

### 1. Stages
- [x] `KnownStage::Done` and `StageChoice` with closing and reopening; unit tests for folded, missing, contacting the customer, "Storniert", and the list for the assistant without it
- [x] `StageChanger`: 100 % when closing, unchanged when reopening; functional tests including a stage changed meanwhile and a lost answer
- [x] Count open subtasks, with tests for other projects and folded stages

### 2. AI and API
- [x] Rules for closing and the schema of the answers; tests that the assistant does not get them
- [x] Suggestions, message draft and `…/sending`; functional tests: closed, reopened, not possible, proposal dropped, subtasks not readable
- [x] Try the rules with the real AI on a few notes: done, ready for acceptance, part finished, reopened, mere addition (10 of 10 invented cases as expected, 3 of them messages)

### 3. Tools
- [x] `read_ticket` and `post_note`; functional tests: closed, reopened, repeated call, `done` refused in a message draft
- [x] Rules for notes and server instructions

### 4. UI
- [x] Hint for open subtasks in the note dialog and when sending; tests: dialog stops with "Erledigt", changed back to unchanged, posted directly without a proposal, reopened
- [x] Texts for errors

### 5. Completion
- [x] Browser check at 375 px and 1200 px and with the keyboard, against the fake Odoo
- [x] Update `docs/design/components.md`
- [x] Lint, tests and build
- [x] Real run by the user (see its result for what was left out)
- [x] Update `tickets.md`, move this plan to the archive, suggest guide entries
