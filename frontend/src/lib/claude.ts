import { apiRequest } from "./api";
import { getTicketEndpoint, type TicketKey } from "./tickets";

// The personal token Claude Code signs in with.
export type ClaudeToken = {
  exists: boolean;
  createdAt: string | null;
  lastUsedAt: string | null;
};

// Only readable right after it was created.
export type NewClaudeToken = {
  token: string;
  command: string;
};

// A call of Claude for a ticket or draft.
export type ClaudeCall = {
  id: number;
  tool: string;
  // "ok", "started", the answer to a request or the code of an error.
  result: string;
  // The changed fields or the number of a new subtask.
  details: string[];
  createdAt: string;
};

export const loadClaudeToken = () => apiRequest<ClaudeToken>("/me/mcp-token");

// Replaces an existing one.
export const createClaudeToken = () => apiRequest<NewClaudeToken>("/me/mcp-token", { method: "POST" });

export const revokeClaudeToken = () => apiRequest<void>("/me/mcp-token", { method: "DELETE" });

export const loadClaudeCallsOfDraft = (id: number) => apiRequest<ClaudeCall[]>(`/ticket-drafts/${id}/mcp-calls`);

export const loadClaudeCalls = (ticket: TicketKey) => apiRequest<ClaudeCall[]>(`${getTicketEndpoint(ticket)}/mcp-calls`);
