import { apiRequest } from "./api";
import type { ListedDraft } from "./ticket-drafts";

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
};

export type TicketAttachment = {
  id: number;
  name: string;
  mimeType: string;
  size: number;
};

export type TicketConversation = {
  messages: TicketMessage[];
  attachments: TicketAttachment[];
};

export const getTicketKey = ({ type, id }: TicketKey) => `${type}-${id}`;

// The detail page of a ticket.
export const getTicketPath = ({ type, id }: TicketKey) => `/tickets/${type}/${id}`;

const endpoint = ({ type, id }: TicketKey) => `/tickets/${type}/${id}` as const;

export const loadTicketList = (archived: boolean) => apiRequest<TicketList>(`/tickets${archived ? "?archived=1" : ""}`);

export const loadTicket = (ticket: TicketKey) => apiRequest<TicketDetails>(endpoint(ticket));

export const loadDescription = (ticket: TicketKey, field: "public" | "internal") =>
  apiRequest<{ html: string }>(`${endpoint(ticket)}/descriptions/${field}`);

export const loadConversation = (ticket: TicketKey) => apiRequest<TicketConversation>(`${endpoint(ticket)}/conversation`);

// Also restores an archived ticket.
export const addTicket = (ticket: TicketKey) => apiRequest<void>(`${endpoint(ticket)}/entry`, { method: "PUT" });

export const setTicketArchived = (ticket: TicketKey, archived: boolean) =>
  apiRequest<void>(`${endpoint(ticket)}/entry`, { method: "PATCH", body: { archived } });

export const removeTicket = (ticket: TicketKey) => apiRequest<void>(`${endpoint(ticket)}/entry`, { method: "DELETE" });

export const setTicketFavorite = ({ type, id }: TicketKey, favorite: boolean) =>
  apiRequest<void>(`/ticket-finder/favorites/${type}/${id}`, { method: favorite ? "PUT" : "DELETE" });
