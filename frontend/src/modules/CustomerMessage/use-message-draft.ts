import { useState } from "react";
import { ApiError } from "@/lib/api";
import {
  changeMessage,
  checkMessage,
  createMessage,
  type CustomerMessage,
  discardMessage,
  loadCustomerMessage,
  type MessageSendingResult,
  type MessageSuggestion,
  undoAssistantChange,
  uploadMessageFile,
} from "@/lib/customer-messages";
import { removeFile, type WaitingFile } from "@/lib/ticket-files";
import type { TicketAttachment, TicketKey } from "@/lib/tickets";
import { useFileUpload } from "@/modules/TicketFiles/use-file-upload";

export type MessageDraftOptions = {
  ticket: TicketKey;
  message: CustomerMessage;
  // Of the ticket, undefined while they load.
  attachments: TicketAttachment[] | undefined;
  // Gets every stored state, null if the draft is gone.
  onChange: (message: CustomerMessage | null) => void;
};

// Another tab or the assistant has changed or discarded the draft.
const CONFLICT_CODES = ["message_outdated", "message_not_found"];

// The stored draft and what was typed since.
export function useMessageDraft({ ticket, message, attachments, onChange }: MessageDraftOptions) {
  const [typedText, setTypedText] = useState<string | null>(null);
  const [typedIds, setTypedIds] = useState<number[] | null>(null);
  const [isPending, setIsPending] = useState(false);
  const [error, setError] = useState<unknown>(null);
  // The version somebody else has saved.
  const [conflict, setConflict] = useState<{ latest: CustomerMessage | null } | null>(null);
  const upload = useFileUpload((file) => uploadMessageFile(message.id, file));
  const text = typedText ?? message.text;
  // An attachment that Odoo no longer has would block the message.
  const attachmentIds = (typedIds ?? message.attachmentIds).filter((id) => !attachments || attachments.some((other) => other.id === id));
  const hasEdits = text !== message.text || (typedIds !== null && String(typedIds) !== String(message.attachmentIds));

  function forgetEdits() {
    setTypedText(null);
    setTypedIds(null);
  }

  // Returns whether it worked, the page shows the error otherwise.
  async function run(action: () => Promise<void>): Promise<boolean> {
    setIsPending(true);
    setError(null);
    let isDone = true;

    try {
      await action();
    } catch (reason) {
      isDone = false;
      const code = reason instanceof ApiError ? (reason.code ?? "") : "";

      try {
        if (CONFLICT_CODES.includes(code)) {
          setConflict({ latest: await loadCustomerMessage(ticket) });
        } else {
          setError(reason);

          // It is being sent in another tab.
          if (code === "message_locked") {
            onChange(await loadCustomerMessage(ticket));
          }
        }
      } catch {
        setError(reason);
      }
    }

    setIsPending(false);

    return isDone;
  }

  async function store(base: CustomerMessage, change: { text: string; proposedStage: CustomerMessage["proposedStage"] }) {
    onChange(await changeMessage(base.id, { version: base.version, attachmentIds, text: change.text.trim(), proposedStage: change.proposedStage }));
    forgetEdits();
  }

  return {
    text,
    setText: setTypedText,
    attachmentIds,
    setAttachmentIds: setTypedIds,
    hasEdits,
    needsSave: hasEdits || attachmentIds.length !== message.attachmentIds.length,
    isPending,
    error,
    setError,
    conflict,
    upload,
    save: () => run(() => store(message, { text, proposedStage: message.proposedStage })),
    apply(suggestion: MessageSuggestion) {
      // Stays in the field if it cannot be saved.
      setTypedText(suggestion.text);

      return run(() => store(message, suggestion));
    },
    // Own changes since then are lost.
    undo: (discardChanges: boolean) =>
      run(async () => {
        onChange(await undoAssistantChange(message, discardChanges));
        forgetEdits();
      }),
    discard: () =>
      run(async () => {
        await discardMessage(message);
        onChange(null);
      }),
    // Asks Odoo for an unclear message.
    async check(): Promise<MessageSendingResult | null> {
      let result: MessageSendingResult | null = null;
      await run(async () => {
        const answer = await checkMessage(message.id);

        if (!answer.sent) {
          onChange(await loadCustomerMessage(ticket));
        }

        result = answer;
      });

      return result;
    },
    async addFiles(files: File[]) {
      setError(null);
      const added = await upload.uploadAll(files);

      if (added.length > 0) {
        onChange({ ...message, files: [...message.files, ...added] });
      }
    },
    removeFile: (file: WaitingFile) =>
      run(async () => {
        await removeFile(file.id);
        onChange({ ...message, files: message.files.filter(({ id }) => id !== file.id) });
      }),
    async resolveConflict(keepsText: boolean) {
      if (!conflict) {
        return;
      }

      const { latest } = conflict;
      setConflict(null);

      if (!keepsText) {
        forgetEdits();
        onChange(latest);

        return;
      }

      await run(async () => {
        // Discarded elsewhere: the own text becomes a new draft.
        const base = latest ?? (await createMessage(ticket, { text: text.trim(), proposedStage: message.proposedStage }));
        await store(base, { text, proposedStage: base.proposedStage });
      });
    },
  };
}
