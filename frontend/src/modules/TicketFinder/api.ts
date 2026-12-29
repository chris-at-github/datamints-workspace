import { apiRequest } from "@/lib/api";
import type { TicketRow, TicketType } from "@/lib/tickets";

// A helpdesk team or project.
export type GroupRow = {
  type: TicketType;
  id: number;
  name: string;
  // Only projects have one.
  customer: string;
  pinned: boolean;
};

// Shown before a search.
export type GroupLists = { pinned: GroupRow[]; recent: GroupRow[] };

export type GroupSearch = {
  groups: GroupRow[];
  // Number of all matches, only the first ones are returned.
  total: number;
};

export type GroupTickets = { group: GroupRow; tickets: TicketRow[] };

type GroupKey = Pick<GroupRow, "type" | "id">;

export const loadFavorites = () => apiRequest<TicketRow[]>("/ticket-finder/favorites");

export const loadRecentlyWorked = () => apiRequest<TicketRow[]>("/ticket-finder/recently-worked");

export const findByNumber = (number: string) => apiRequest<TicketRow[]>(`/ticket-finder/number/${number}`);

export const loadGroups = (type: TicketType) => apiRequest<GroupLists>(`/ticket-finder/groups/${type}`);

export const searchGroups = (type: TicketType, query: string) =>
  apiRequest<GroupSearch>(`/ticket-finder/groups/${type}/search?query=${encodeURIComponent(query)}`);

export const loadGroupTickets = ({ type, id }: GroupKey, onlyAssigned: boolean) =>
  apiRequest<GroupTickets>(`/ticket-finder/groups/${type}/${id}/tickets?onlyAssigned=${onlyAssigned ? 1 : 0}`);

export const setGroupPinned = ({ type, id }: GroupKey, pinned: boolean) =>
  apiRequest<void>(`/ticket-finder/groups/${type}/${id}/pin`, { method: pinned ? "PUT" : "DELETE" });
