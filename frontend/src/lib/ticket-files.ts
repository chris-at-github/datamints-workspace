import { ApiError, apiRequest } from "./api";
import { getTicketEndpoint, type TicketKey } from "./tickets";

// waiting: only in the workspace; transferring: a request is sending it to Odoo; unclear: Odoo did
// not confirm that it arrived.
export type WaitingFileState = "waiting" | "transferring" | "unclear";

// An attached file that is not in Odoo yet.
export type WaitingFile = {
  id: number;
  name: string;
  mimeType: string;
  size: number;
  state: WaitingFileState;
};

export type FileTransferResult = {
  // The files that are still not in Odoo.
  files: WaitingFile[];
  // Why Odoo refused a file while others arrived.
  refusal: string | null;
};

// Limit and types of the API, which checks them again.
const MAX_FILE_BYTES = 10 * 1024 * 1024;
export const FILE_EXTENSIONS = [
  ".png", ".jpg", ".jpeg", ".webp", ".gif", ".pdf", ".csv", ".txt", ".log",
  ".json", ".md", ".xlsx", ".docx", ".pptx", ".zip", ".eml", ".msg",
] as const;

export async function uploadFile(path: `/${string}`, file: File): Promise<WaitingFile> {
  // Without sending it first.
  if (file.size > MAX_FILE_BYTES) {
    throw new ApiError(413, "file_too_large", "The file is too large.");
  }

  const body = new FormData();
  body.append("file", file);

  return apiRequest<WaitingFile>(path, { method: "POST", body });
}

export const uploadDraftFile = (draftId: number, file: File) => uploadFile(`/ticket-drafts/${draftId}/files`, file);

export const uploadTicketFile = (ticket: TicketKey, file: File) => uploadFile(`${getTicketEndpoint(ticket)}/files`, file);

export const loadTicketFiles = (ticket: TicketKey) => apiRequest<WaitingFile[]>(`${getTicketEndpoint(ticket)}/files`);

export const removeFile = (id: number) => apiRequest<void>(`/ticket-files/${id}`, { method: "DELETE" });

// Sends all waiting files of the ticket to Odoo.
export const transferFiles = (ticket: TicketKey) =>
  apiRequest<FileTransferResult>(`${getTicketEndpoint(ticket)}/files/transfer`, { method: "POST" });
