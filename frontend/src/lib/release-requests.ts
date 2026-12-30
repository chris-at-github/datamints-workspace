import { apiRequest } from "./api";
import type { TicketReference } from "./ticket-drafts";
import type { TicketKey } from "./tickets";

// Claude asks for a ticket.
export type ReleaseRequest = {
  id: number;
  number: string;
  createdAt: string;
  // Two if a helpdesk ticket and a task share the number.
  tickets: TicketReference[];
};

export const loadReleaseRequests = () => apiRequest<ReleaseRequest[]>("/release-requests");

// Also adds the ticket to the own list.
export const releaseRequestedTicket = (requestId: number, { type, id }: TicketKey) =>
  apiRequest<void>(`/release-requests/${requestId}/release`, { method: "POST", body: { type, id } });

export const rejectReleaseRequest = (requestId: number) =>
  apiRequest<void>(`/release-requests/${requestId}/rejection`, { method: "POST" });
