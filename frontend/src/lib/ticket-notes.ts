import { apiRequest } from "./api";
import { type WaitingFile, uploadFile } from "./ticket-files";
import type { ChosenStage, StageProblem, StageSelection } from "./ticket-stages";
import type { TicketText } from "./ticket-texts";
import { getTicketEndpoint, type TicketKey } from "./tickets";

// waiting: only in the workspace; posting: a request is sending it to Odoo; unclear: Odoo did not
// confirm that it arrived.
export type UnpostedNoteState = "waiting" | "posting" | "unclear";

// An own note that is not confirmed in Odoo.
export type UnpostedNote = {
  id: number;
  // Markdown.
  text: string;
  state: UnpostedNoteState;
  createdAt: string;
  files: WaitingFile[];
  byAssistant: boolean;
};

export type NoteSuggestion = {
  text: string;
  // Speaks against posting the text, empty if nothing does.
  contradiction: string;
  // Smaller hints for the author.
  feedback: string;
  // The stage the AI proposes with the choices, null if it should stay.
  stage: StageSelection | null;
};

export const loadUnpostedNotes = (ticket: TicketKey) => apiRequest<UnpostedNote[]>(`${getTicketEndpoint(ticket)}/notes`);

// Stores the note in the workspace, nothing reaches Odoo yet.
export const createNote = (ticket: TicketKey, text: string) =>
  apiRequest<{ id: number }>(`${getTicketEndpoint(ticket)}/notes`, { method: "POST", body: { text } });

export const changeNote = (id: number, text: string) => apiRequest<void>(`/ticket-notes/${id}`, { method: "PUT", body: { text } });

export const uploadNoteFile = (id: number, file: File) => uploadFile(`/ticket-notes/${id}/files`, file);

// Also after a lost answer: Odoo is asked first whether it has the note.
// Returns why the stage did not change, null if it did or was not meant to.
export const postNote = async (id: number, stage: ChosenStage | null = null): Promise<StageProblem | null> =>
  (await apiRequest<{ stageProblem: StageProblem } | undefined>(`/ticket-notes/${id}/posting`, {
    method: "POST",
    body: stage ? { stage } : undefined,
  }))?.stageProblem ?? null;

export const discardNote = (id: number) => apiRequest<void>(`/ticket-notes/${id}`, { method: "DELETE" });

// Nothing is stored. A note that is changed is named by its message.
export const suggestNote = (
  ticket: TicketKey,
  request: { text: string; instruction: string; files: string[]; message?: number },
) => apiRequest<NoteSuggestion>(`${getTicketEndpoint(ticket)}/notes/suggestion`, { method: "POST", body: request });

const getTextEndpoint = (ticket: TicketKey, message: number) => `${getTicketEndpoint(ticket)}/messages/${message}/text` as const;

// The text of an own note in Odoo.
export const loadNoteText = (ticket: TicketKey, message: number) => apiRequest<TicketText>(getTextEndpoint(ticket, message));

// Refused with "note_changed" if the note has another version in Odoo by now.
export const changeNoteText = (
  ticket: TicketKey,
  message: number,
  change: { text: string; hash: string; acceptFormattingLoss: boolean },
) => apiRequest<void>(getTextEndpoint(ticket, message), { method: "PATCH", body: change });
