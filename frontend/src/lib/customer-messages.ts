import { apiRequest } from "./api";
import { uploadFile, type WaitingFile } from "./ticket-files";
import type { UnpostedNoteState } from "./ticket-notes";
import type { KnownStage, StageProblem, StageSelection } from "./ticket-stages";
import { getTicketEndpoint, type TicketAttachment, type TicketKey } from "./tickets";

// An own message to the customer that is not confirmed in Odoo.
export type CustomerMessage = {
  id: number;
  // Refused with "message_outdated" if it is not the current one.
  version: number;
  // Markdown.
  text: string;
  // Chosen attachments of the ticket.
  attachmentIds: number[];
  // New files, not in Odoo yet.
  files: WaitingFile[];
  proposedStage: KnownStage | null;
  state: UnpostedNoteState;
  // From then on Odoo can be asked for an unclear message.
  checkableAt: string | null;
  // Whether the last change of the assistant can be taken back.
  undoable: boolean;
  // False if the user wrote or changed it since.
  lastChangedByAssistant: boolean;
};

export type MessageSuggestion = {
  text: string;
  contradiction: string;
  feedback: string;
  proposedStage: KnownStage | null;
};

export type MessageRecipient = {
  id: number;
  name: string;
  // Empty if Odoo has none.
  email: string;
  delivery: "email" | "inbox";
};

// Everything the user confirms.
export type MessageSending = {
  // Identifies what is shown, sending needs it.
  state: string;
  // Cleaned by the API.
  html: string;
  recipients: MessageRecipient[];
  attachments: TicketAttachment[];
  files: WaitingFile[];
  stage: StageSelection;
};

export type MessageSendingResult = {
  // False only after asking for an unclear message that never arrived.
  sent: boolean;
  stageProblem: StageProblem | null;
};

// Together more than many mailboxes take.
export const LARGE_ATTACHMENTS_BYTES = 3 * 1024 * 1024;

const getEndpoint = (ticket: TicketKey) => `${getTicketEndpoint(ticket)}/customer-message` as const;

// Null if there is none.
export const loadCustomerMessage = async (ticket: TicketKey) =>
  (await apiRequest<{ message: CustomerMessage | null }>(getEndpoint(ticket))).message;

export type MessagePreview = {
  // Cleaned by the API.
  html: string;
  // Names of the formatting a message cannot have.
  forbidden: string[];
};

export const previewMessage = (markdown: string) =>
  apiRequest<MessagePreview>("/customer-messages/preview", { method: "POST", body: { markdown } });

// Nothing is stored.
export const suggestMessage = (ticket: TicketKey, request: { text: string; instruction: string; files: string[] }) =>
  apiRequest<MessageSuggestion>(`${getEndpoint(ticket)}/suggestion`, { method: "POST", body: request });

// Stores the draft in the workspace, nothing reaches Odoo.
export const createMessage = (ticket: TicketKey, request: { text: string; proposedStage: KnownStage | null }) =>
  apiRequest<CustomerMessage>(getEndpoint(ticket), { method: "POST", body: request });

export const changeMessage = (
  id: number,
  change: { version: number; text: string; attachmentIds: number[]; proposedStage: KnownStage | null },
) => apiRequest<CustomerMessage>(`/customer-messages/${id}`, { method: "PUT", body: change });

// Refused with "changed_since_assistant" if own changes would be lost, unless they may be.
export const undoAssistantChange = ({ id, version }: CustomerMessage, discardChanges: boolean) =>
  apiRequest<CustomerMessage>(`/customer-messages/${id}/assistant-change?version=${version}${discardChanges ? "&discardChanges=1" : ""}`, { method: "DELETE" });

export const discardMessage = ({ id, version }: CustomerMessage) =>
  apiRequest<void>(`/customer-messages/${id}?version=${version}`, { method: "DELETE" });

export const uploadMessageFile = (id: number, file: File) => uploadFile(`/customer-messages/${id}/files`, file);

export const loadSending = (id: number) => apiRequest<MessageSending>(`/customer-messages/${id}/sending`);

// Reaches the customer.
export const sendMessage = (id: number, confirmed: { state: string; stage: number | null }) =>
  apiRequest<MessageSendingResult>(`/customer-messages/${id}/sending`, { method: "POST", body: confirmed });

// Asks Odoo after a lost answer, never sends again.
export const checkMessage = (id: number) => apiRequest<MessageSendingResult>(`/customer-messages/${id}/check`, { method: "POST" });
