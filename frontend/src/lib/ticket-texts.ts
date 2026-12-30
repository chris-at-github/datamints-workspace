import { apiRequest } from "./api";
import type { DraftTexts } from "./ticket-drafts";
import { getTicketEndpoint, type TicketKey } from "./tickets";

// Title, description and internal description; the descriptions are Markdown.
export type TextField = keyof DraftTexts;

export const TEXT_FIELDS: TextField[] = ["title", "description", "internalDescription"];

export const TEXT_LABELS: Record<TextField, string> = {
  title: "Title",
  description: "Description",
  internalDescription: "Internal description",
};

const LOSS_LABELS = {
  color: "colors",
  font_size: "font sizes",
  alignment: "alignment",
  underline: "underlined text",
  script: "subscript and superscript",
  table: "table layout",
  image_layout: "image sizes",
  other: "other elements, e.g. videos or buttons",
};

export type FormattingLoss = keyof typeof LOSS_LABELS;

export type TicketText = {
  // null if it is too long to be edited here.
  text: string | null;
  // The version in Odoo. A change names the version it is based on.
  hash: string;
  // Formatting that gets lost when the text is changed.
  losses: FormattingLoss[];
};

export type TicketTexts = Record<TextField, TicketText>;

export type TicketTextsChange = Partial<Record<TextField, { text: string; hash: string }>> & {
  acceptFormattingLoss: boolean;
};

// An own change that can be taken back for a day.
export type TicketRevision = {
  id: number;
  createdAt: string;
  // The texts from before the change.
  texts: {
    field: TextField;
    text: string | null;
    // The version the change left in Odoo, null if Odoo did not confirm it.
    writtenHash: string | null;
  }[];
};

export type Suggestion = {
  texts: DraftTexts;
  // Notes of the AI for the author.
  feedback: string;
};

export const describeLosses = (losses: FormattingLoss[]) => losses.map((loss) => LOSS_LABELS[loss]).join(", ");

export const getEditPath = ({ type, id }: TicketKey) => `/tickets/${type}/${id}/edit`;

export const loadTicketTexts = (ticket: TicketKey) => apiRequest<TicketTexts>(`${getTicketEndpoint(ticket)}/texts`);

// Refused with "ticket_changed" if a text has another version in Odoo by now.
export const changeTicketTexts = (ticket: TicketKey, change: TicketTextsChange) =>
  apiRequest<void>(`${getTicketEndpoint(ticket)}/texts`, { method: "PATCH", body: change });

// Nothing is stored, the texts only go back to the editor.
export const suggestTexts = (ticket: TicketKey, request: DraftTexts & { instruction: string; includeConversation: boolean }) =>
  apiRequest<Suggestion>(`${getTicketEndpoint(ticket)}/suggestion`, { method: "POST", body: request });

export const loadRevisions = (ticket: TicketKey) => apiRequest<TicketRevision[]>(`${getTicketEndpoint(ticket)}/revisions`);

// Replaces only the given versions, otherwise refused with "ticket_changed".
export const restoreRevision = (ticket: TicketKey, revision: number, hashes: Partial<Record<TextField, string>>) =>
  apiRequest<void>(`${getTicketEndpoint(ticket)}/revisions/${revision}/restoration`, { method: "POST", body: hashes });
