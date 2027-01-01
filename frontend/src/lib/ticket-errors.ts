import { ApiError } from "./api";
import { errorMessage } from "./error-message";

const MESSAGES: Record<string, string> = {
  odoo_key_missing: "Your Odoo API key is missing.",
  odoo_key_rejected: "Odoo no longer accepts your API key.",
  odoo_writing_disabled: "Writing to Odoo is switched off.",
  odoo_unreachable: "Odoo does not respond. Try again in a moment.",
  ticket_not_found: "Odoo has no such ticket, or you may not read it.",
  group_not_found: "Odoo has no such team or project, or you may not read it.",
  ticket_not_in_list: "The ticket is not in your list anymore.",
  draft_not_found: "The draft does not exist anymore.",
  draft_empty: "Enter a title or a raw text.",
  draft_locked: "The draft cannot be changed, its ticket is being created or exists already.",
  draft_without_title: "The draft needs a title.",
  draft_without_target: "Choose a team or a project first.",
  draft_not_unclear: "The state of the draft has changed. Reload the page.",
  creation_unclear: "Odoo did not confirm whether the ticket was created.",
  creation_may_be_running: "Odoo may still be creating the ticket. Try again in a moment.",
  ticket_not_read: "The ticket was created, but could not be read from Odoo.",
  ticket_does_not_match: "The ticket does not belong to this draft.",
  parent_not_in_list: "The parent task is not in your list anymore.",
  parent_not_found: "Odoo has no such parent task, or you may not read it.",
  parent_is_subtask: "A subtask cannot have subtasks.",
  parent_without_project: "The parent task belongs to no project.",
  ticket_archived: "The ticket is in the archive.",
  release_request_not_found: "The request has expired or was already answered.",
  ticket_changed: "The ticket was changed in Odoo meanwhile.",
  text_too_long: "The description is too long to be changed here.",
  formatting_loss: "The change would lose formatting. Close the dialog and try again.",
  change_unclear: "Odoo did not confirm the change. Try again, nothing is saved twice.",
  revision_not_found: "The previous texts are no longer available.",
  note_not_found: "The note does not exist anymore.",
  note_locked: "The note may already be in Odoo. Close the dialog and look at the conversation.",
  note_may_be_posting: "Odoo may still be working on the note. Try again in a minute.",
  note_unclear: "Odoo did not confirm whether the note arrived. Try again in a minute, it is not posted twice.",
  note_not_editable: "The note cannot be changed here anymore.",
  note_changed: "The note was changed in Odoo meanwhile.",
  message_not_found: "The message draft does not exist anymore.",
  message_exists: "The ticket already has a message that is not sent. Reload the page.",
  message_outdated: "The message draft was changed elsewhere.",
  message_locked: "The message may already be in Odoo.",
  message_changed: "The message, its recipients or the ticket have changed. Check again before sending.",
  message_without_recipients: "Nobody would get the message.",
  message_attachment_missing: "Odoo no longer has one of the attachments. Close the dialog and check the draft.",
  message_may_be_posting: "Odoo may still be working on the message. Try again in a minute.",
  message_unclear: "Odoo did not confirm whether the message arrived.",
  stage_unavailable: "The ticket can no longer go to this stage. Reload and check again.",
  file_too_large: "The file is larger than 10 MB.",
  file_empty: "The file is empty.",
  file_incomplete: "The file did not arrive completely. Try again.",
  file_type_not_allowed: "This file type is not allowed.",
  file_content_mismatch: "The content does not match the file extension.",
  file_not_found: "The file does not exist anymore.",
  file_locked: "The file may already be in Odoo.",
  too_many_files: "Only 10 files can wait at a time.",
  transfer_may_be_running: "Odoo may still be receiving the files. Try again in a minute.",
  ai_not_configured: "The AI preparation is not set up.",
  ai_access_denied: "The AI provider does not accept the API key, or the credit is used up.",
  ai_unavailable: "The AI does not respond. Try again in a moment.",
  ai_refused: "The AI declined to work on this text.",
  ai_answer_invalid: "The AI gave no usable answer. Try again.",
  ai_error: "The AI answered with an error.",
  nothing_to_prepare: "Enter a description or an instruction first.",
  changed_since_assistant: "The draft was changed since then.",
  nothing_to_undo: "There is nothing to undo anymore.",
  draft_outdated: "The draft was changed elsewhere. Check the current version.",
  draft_changed: "The draft was changed meanwhile, so the answer of the AI was discarded.",
  transfer_unclear: "Odoo did not confirm whether the files arrived. Try again in a minute.",
};

const FALLBACK = "Odoo answered with an error.";

// The text for a stable error code, e.g. of a list that could not be refreshed.
export const ticketCodeMessage = (code: string) => MESSAGES[code] ?? FALLBACK;

// Errors whose reason only the API knows, e.g. the name of a stage or the message of Odoo.
const PREFIXES: Record<string, string> = {
  ticket_rejected: "Odoo did not create the ticket: ",
  change_rejected: "Odoo did not accept the change: ",
  note_rejected: "Odoo did not accept the note: ",
  message_rejected: "Odoo did not accept the message: ",
  message_format: "",
  files_rejected: "Odoo did not accept the files: ",
  stage_missing: "",
  stage_sends_mail: "",
};

// The text for a failed request; throws what the page cannot explain, e.g. a missing login.
export function ticketErrorMessage(error: unknown): string {
  const prefix = error instanceof ApiError ? PREFIXES[error.code ?? ""] : undefined;

  return prefix === undefined ? errorMessage(error, MESSAGES, FALLBACK) : prefix + (error as ApiError).message;
}
