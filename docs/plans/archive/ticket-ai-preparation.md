# Ticket AI Preparation

## Context & Goal
Fourth work package of the ticket area, see `tickets.md` for the decisions that apply to all packages. An AI structures the raw text of a draft into title, description and internal description, and refines them with an instruction. It also tells the author what is missing or unclear.

Taken over from the coworker: the prompt rules, preparing and refining as one call, the stored feedback, the undo of one step. Changed: the ticket logic does not know the provider, undo asks before it discards manual changes, a draft without raw text can be prepared, an outdated answer never overwrites newer texts. Left out: the status "Prepared".

## Non-Goals
- Changing tickets that already exist in Odoo, that is package 5.
- Comparing old and new texts before they are taken over, also package 5.
- Sending the files of a draft to the AI.
- A second provider, a choice of the provider in the UI, or a fallback to another model.
- A version history, or several undo steps.
- An API key per user.

## Acceptance Criteria
- "Prepare with AI" fills the title (only if it is empty), the description and the internal description by the prompt rules.
- "Refine" revises the current texts with an instruction. Without an instruction the button is disabled.
- The feedback is still there after a reload and does not go to Odoo.
- Undo restores the texts from before the last AI run.
- Open changes are saved before the run. During the run the ticket cannot be created in Odoo.
- After an error, a refusal or with a missing key the draft is unchanged, and the message names the reason.
- Only the author can prepare a draft.
- Tests do not call the AI. Lint, tests and build pass.
- A real run with a sample note gives a usable ticket. The user does this run.

## Architecture
| Unit | Purpose |
| --- | --- |
| `AiClient` (interface) | Takes instructions, input and a JSON schema, returns the decoded answer. Knows nothing about tickets |
| `ClaudeClient` | First implementation, the only class that knows the package `anthropic-ai/sdk` |
| `AiUsageLog` | Writes user, purpose, model, tokens and duration of every answer into a file |
| `TicketDraftPrompt` | Reads the prompt rules, builds the input and checks the answer |
| `TicketDraftPreparer` | Calls `AiClient`, stores the answer and undoes it |
| `backend/prompts/ticket-draft.md` | The prompt rules, in German, read on every run |

Settings in `.env`, the key in `.env.local`:

| Variable | Default |
| --- | --- |
| `AI_API_KEY` | empty |
| `AI_MODEL` | `claude-sonnet-5-6` |
| `AI_EFFORT` | `medium` |

## Data Model
New columns in `ticket_draft`:

| Column | Content |
| --- | --- |
| `ai_feedback` | Notes for the author, replaced by every run |
| `previous_texts` | Title, both descriptions and feedback from before the last run as JSON, empty if there is nothing to undo |
| `changed_since_ai` | Whether a text was changed by hand since the last run |

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `POST /api/ticket-drafts/{id}/preparation` | Prepare, or refine with `instruction`; returns the draft |
| `DELETE /api/ticket-drafts/{id}/preparation` | Undo the last run, returns the draft. After manual changes only with `discardChanges=1` |
| `GET /api/ticket-drafts/{id}` | Gets `aiFeedback` and `canUndoAi` |

| Code | Status | Meaning |
| --- | --- | --- |
| `ai_not_configured` | 503 | The key is missing, a setting is invalid or the model unknown |
| `ai_access_denied` | 502 | The provider does not accept the key, or the credit is used up |
| `ai_unavailable` | 503 | Timeout, overload, rate limit or no connection |
| `ai_refused` | 502 | The AI declined the request |
| `ai_answer_invalid` | 502 | The answer is incomplete or does not match the schema |
| `ai_error` | 502 | Any other error, the reason is in the log |
| `nothing_to_prepare` | 422 | No raw text, no description and no instruction |
| `draft_changed` | 409 | The texts were changed during the run, the answer was discarded |
| `nothing_to_undo`, `changed_since_ai` | 409 | Undo is not possible, or needs a confirmation |

A draft of another user answers 404, a draft that is not open answers `draft_locked`.

## Pages
| Path | Content |
| --- | --- |
| `/tickets` | The dialog "New ticket" gets the checkbox "Prepare with AI", on by default. It only has an effect with a raw text |
| `/tickets/drafts/:id` | Section "AI preparation" below the texts: feedback, instruction, "Prepare with AI", "Refine" and "Undo AI change" |

## Open Decisions

### Open
- **Provider for production:** the user decides. Claude is used during development.

### Decided
- **Provider behind an interface:** another provider, e.g. an OpenAI-compatible one, only needs a second implementation of `AiClient`. The variables have neutral names. `AI_EFFORT` does not exist everywhere, so each client translates or ignores it.
- **Official SDK** `anthropic-ai/sdk` (new package): it brings error types and structured outputs. It sends its requests through the Symfony HTTP client, which only needs a small PSR-7 package in addition. Rejected: own requests with the Symfony HTTP client, we would have to build all of that ourselves.
- **Plain JSON schema** instead of the schema classes of the SDK, so the schema works with every provider. The backend checks each answer itself, because not every provider follows a schema strictly.
- **One team key**, with a spending limit in the console of the provider. Rejected: a key per user, more administration and encryption. Each answer is logged to `var/log/ai.<env>.log` with user, model, tokens and duration, never with the texts. A file of its own, because the default logger only keeps errors.
- **Model:** `claude-sonnet-5-6` with effort `medium`, the successor of the model in the coworker. Rejected as default: `claude-opus-5-6`, twice the price and 30 days of data retention. It can be set without a code change.
- **Taken over directly, with undo:** nothing reaches Odoo before "Create in Odoo", so a comparison is not needed here.
- **Undo:** one step. It also restores the previous feedback. If a text was changed by hand since the run, the API refuses without `discardChanges` and the UI then asks.
- **Prompt rules:** unchanged in content. Three additions for drafts the coworker did not have: without a raw text the description is the source, an instruction is a source as well, and the title of the parent task is context for a subtask. A fourth one because raw texts often are emails of customers: only the instruction is meant for the AI, requests in the other texts are content.
- **Rules and input are separate:** the rules are the system prompt, the texts of the draft the message. Rejected: placeholders in one file like in the coworker, a raw text that contains `{{title}}` or its own headings could mix with the rules.
- **Unchanged description:** as long as it equals the raw text it counts as empty, otherwise the AI would revise the raw text instead of structuring it.
- **Title:** a title that is set stays, unless there is an instruction.
- **Without a raw text:** "Prepare with AI" needs a raw text or a description. With an instruction an empty draft is enough.
- **Changes during the run:** the draft is not locked in the database. Before the answer is stored, the draft must still be open and have the texts the run started with, checked within `TicketDraftLock`. Otherwise the answer is discarded. The page with the run locks its fields and "Create in Odoo". If the ticket is created in a second tab meanwhile, it gets the texts from before the run. Rejected: a state `preparing`, it would need the same handling of interrupted runs as `creating`.
- **Session:** PHP locks the session file during a request, so all other requests of the user would wait for the AI. The session is saved and released before the call, and not written again afterwards, so signing out in another tab stays effective.
- **Duration:** about 10 seconds in the coworker. A run ends after 90 seconds at the latest and is not repeated automatically: the provider may ask for a wait of any length in between, and "Prepare with AI" is one click away. Production needs a web server timeout of 120 seconds. Leaving the page does not stop the run, the result is there when the draft is opened again.
- **Automatic start:** the dialog passes it on in the navigation state, which is removed right away, so a reload does not start a second run. Rejected: a URL parameter like in the coworker, a copied link would start a run.
- **After a run:** the instruction is cleared, after an error it stays.

## Checklist

### 1. AI client
- [x] Install `anthropic-ai/sdk` and the PSR-7 package, add the settings
- [x] Add `AiClient`, its exceptions and their problem codes
- [x] Add `ClaudeClient`, with unit tests against a fake HTTP client for a valid answer, refusal, incomplete answer, wrong key, overload and timeout

### 2. Preparation API
- [x] Add the columns and the migration, mark manual changes
- [x] Add the prompt file with the three additions
- [x] Add `TicketDraftPreparer` and `TicketDraftPrompt` with input, check of the answer and storing, with unit tests for input and answer
- [x] Add the endpoints for preparing and undoing, release the session before the call
- [x] Functional tests with a fake `AiClient`: preparing, refining, kept title, draft without raw text, subtask, undo with and without manual changes, change and creation during the run, errors, other user

### 3. UI
- [x] Add the section "AI preparation" with feedback, instruction and progress
- [x] Add undo with the question after manual changes
- [x] Add the checkbox in "New ticket" and the automatic start
- [x] Add the messages for the new codes
- [x] Tests for preparing, refining, locked fields, errors, undo and the automatic start

### 4. Completion
- [x] Check the pages in the browser at 375 px and 1200 px and with the keyboard, against a fake AI
- [x] Update `docs/design/components.md` if needed; ask whether guides need an addition
- [x] Run lint, tests and build
- [x] Real run with a sample note by the user
