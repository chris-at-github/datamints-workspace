import { apiRequest } from "./api";
import type { WaitingFile } from "./ticket-files";
import type { TicketKey, TicketType } from "./tickets";

// open: can be changed; creating: a request is creating the ticket; unclear: Odoo may have created
// the ticket; created: the ticket exists, but could not be read from Odoo yet.
export type DraftState = "open" | "creating" | "unclear" | "created";

// A ticket with its last known values.
export type TicketReference = TicketKey & {
  number: string;
  title: string;
  group: string;
};

// A draft in the own list.
export type ListedDraft = {
  id: number;
  state: DraftState;
  title: string;
  // Unknown until a team or project is chosen.
  type: TicketType | null;
  group: string;
  // The parent task of a subtask.
  parent: TicketReference | null;
  lastActivityAt: string;
};

// The texts of a draft; the descriptions are Markdown.
export type DraftTexts = {
  title: string;
  description: string;
  internalDescription: string;
};

export type TicketDraft = DraftTexts & {
  id: number;
  state: DraftState;
  // Never changes.
  rawText: string;
  // Whether the ticket gets the raw text below its description.
  includeRawText: boolean;
  // Helpdesk team or project; a subtask has none, it belongs to the project of its parent.
  target: { type: TicketType; id: number; name: string; customer: string } | null;
  parent: TicketReference | null;
  archived: boolean;
  lastActivityAt: string;
  // From when an unclear draft can be opened again.
  reopenableAt: string | null;
  ticket: TicketReference | null;
  files: WaitingFile[];
};

export type DraftChange = Partial<DraftTexts> & {
  includeRawText?: boolean;
  target?: TicketKey;
  archived?: boolean;
};

export type CreatedTicket = TicketKey & {
  // What could not be completed in Odoo.
  warnings: ("sale_line_missing" | "not_in_project_views")[];
};

// Limits of the API.
export const MAX_TITLE_LENGTH = 500;
export const MAX_TEXT_LENGTH = 200_000;

export const UNTITLED = "Untitled draft";

export const getDraftPath = (id: number) => `/tickets/drafts/${id}`;

const endpoint = (id: number) => `/ticket-drafts/${id}` as const;

export const createDraft = (draft: { title: string; rawText: string } | { parentId: number }) =>
  apiRequest<TicketDraft>("/ticket-drafts", { method: "POST", body: draft });

export const loadDraft = (id: number) => apiRequest<TicketDraft>(endpoint(id));

export const changeDraft = (id: number, change: DraftChange) =>
  apiRequest<TicketDraft>(endpoint(id), { method: "PATCH", body: change });

export const deleteDraft = (id: number) => apiRequest<void>(endpoint(id), { method: "DELETE" });

// Safe HTML, as the text will look in Odoo.
export const previewMarkdown = (markdown: string) =>
  apiRequest<{ html: string }>("/ticket-drafts/preview", { method: "POST", body: { markdown } });

export const createTicketFromDraft = (id: number) => apiRequest<CreatedTicket>(`${endpoint(id)}/ticket`, { method: "POST" });

// Tickets in Odoo an unclear draft may have become.
export const loadDraftMatches = (id: number) => apiRequest<TicketReference[]>(`${endpoint(id)}/matches`);

export const linkDraft = (id: number, ticketId: number) =>
  apiRequest<CreatedTicket>(`${endpoint(id)}/ticket`, { method: "PUT", body: { id: ticketId } });

export const reopenDraft = (id: number) => apiRequest<void>(`${endpoint(id)}/lock`, { method: "DELETE" });
