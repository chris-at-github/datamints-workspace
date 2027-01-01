import { apiRequest } from "./api";
import type { ListedDraft } from "./ticket-drafts";
import type { UnpostedNoteState } from "./ticket-notes";

export type TicketType = "helpdesk" | "project";

// Identifies a ticket: the id of the Odoo record, which can differ from the number.
export type TicketKey = {
  type: TicketType;
  id: number;
};

// A ticket in the finder.
export type TicketRow = TicketKey & {
  number: string;
  title: string;
  stage: string;
  // Name of the helpdesk team or project.
  group: string;
  favorite: boolean;
  // Whether the ticket is in the own list.
  added: boolean;
};

// A ticket in the own list.
export type ListedTicket = TicketKey & {
  number: string;
  title: string;
  stage: string;
  group: string;
  odooUrl: string;
  lastActivityAt: string;
  // False if Odoo no longer returns the ticket.
  available: boolean;
  // Files without a note that are not in Odoo yet.
  hasWaitingFiles: boolean;
  // Own notes that are not confirmed in Odoo.
  hasUnpostedNotes: boolean;
  // The state of an own message to the customer that is not confirmed in Odoo.
  customerMessage: UnpostedNoteState | null;
  // For the Claude of the user.
  released: boolean;
};

export type TicketList = {
  tickets: ListedTicket[];
  drafts: ListedDraft[];
  // Code of the error if the list shows the last known values.
  refreshError: string | null;
};

export type RelatedTicket = {
  id: number;
  number: string;
  title: string;
  // Unknown for a parent.
  stage: string | null;
};

export type TicketDetails = TicketKey & {
  number: string;
  title: string;
  stage: string;
  group: string;
  odooUrl: string;
  parent: RelatedTicket | null;
  subtasks: RelatedTicket[];
  added: boolean;
  archived: boolean;
  // For the Claude of the user.
  released: boolean;
  favorite: boolean;
  // The text the user created the ticket from.
  rawText: string | null;
};

export type TicketMessage = {
  id: number;
  date: string;
  author: string;
  // A note the customer cannot see.
  internal: boolean;
  // Cleaned by the API.
  html: string;
  attachments: string[];
  // An own note that can be changed here.
  editable: boolean;
  // Written by Claude for the user, colleagues do not see that.
  byAssistant: boolean;
};

export type TicketAttachment = {
  id: number;
  name: string;
  mimeType: string;
  size: number;
  // The download in Odoo, which needs a login there.
  url: string;
  // Only known from internal notes.
  internal: boolean;
};

export type TicketConversation = {
  messages: TicketMessage[];
  attachments: TicketAttachment[];
  // The AI does not get the oldest messages.
  isTooLongForAi: boolean;
};

export const getTicketKey = ({ type, id }: TicketKey) => `${type}-${id}`;

// The detail page of a ticket.
export const getTicketPath = ({ type, id }: TicketKey) => `/tickets/${type}/${id}`;

export const getTicketEndpoint = ({ type, id }: TicketKey) => `/tickets/${type}/${id}` as const;

export const loadTicketList = (archived: boolean) => apiRequest<TicketList>(`/tickets${archived ? "?archived=1" : ""}`);

export const loadTicket = (ticket: TicketKey) => apiRequest<TicketDetails>(getTicketEndpoint(ticket));

export const loadDescription = (ticket: TicketKey, field: "public" | "internal") =>
  apiRequest<{ html: string }>(`${getTicketEndpoint(ticket)}/descriptions/${field}`);

export const loadConversation = (ticket: TicketKey) => apiRequest<TicketConversation>(`${getTicketEndpoint(ticket)}/conversation`);

// Also restores an archived ticket. Released tickets can be read by Claude.
export const addTicket = (ticket: TicketKey, released: boolean) =>
  apiRequest<void>(`${getTicketEndpoint(ticket)}/entry`, { method: "PUT", body: { released } });

export const setTicketArchived = (ticket: TicketKey, archived: boolean) =>
  apiRequest<void>(`${getTicketEndpoint(ticket)}/entry`, { method: "PATCH", body: { archived } });

export const setTicketReleased = (ticket: TicketKey, released: boolean) =>
  apiRequest<void>(`${getTicketEndpoint(ticket)}/entry`, { method: "PATCH", body: { released } });

export const removeTicket = (ticket: TicketKey) => apiRequest<void>(`${getTicketEndpoint(ticket)}/entry`, { method: "DELETE" });

export const setTicketFavorite = ({ type, id }: TicketKey, favorite: boolean) =>
  apiRequest<void>(`/ticket-finder/favorites/${type}/${id}`, { method: favorite ? "PUT" : "DELETE" });
