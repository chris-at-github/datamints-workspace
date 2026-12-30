import { RefreshCwIcon, SendIcon } from "lucide-react";
import { type RefObject, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { Alert } from "@/components/Alert/Alert";
import { Dialog } from "@/components/Dialog";
import { useToast } from "@/components/Toast/Toast";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { UnpostedNote } from "@/lib/ticket-notes";
import type { TicketKey } from "@/lib/tickets";
import { useLeaveGuard } from "@/lib/use-leave-guard";
import { DiscardDialog } from "@/modules/DiscardDialog/DiscardDialog";
import { Contradiction } from "@/modules/TicketInput/Contradiction";
import { InputFooter } from "@/modules/TicketInput/InputFooter";
import { TicketInputFields } from "@/modules/TicketInput/TicketInputFields";
import { NoteFiles } from "./NoteFiles";
import { NoteVersion } from "./NoteVersion";
import { useNoteDraft } from "./use-note-draft";

export type NewNoteDialogProps = {
  ticket: TicketKey;
  // Continues a note that was not posted, null for a new one.
  note: UnpostedNote | null;
  isConversationTooLong: boolean;
  // Gets the focus after posting, the button that opened the dialog may be gone.
  finalFocusRef: RefObject<HTMLElement | null>;
  // Called with the hints of the AI, or null if nothing was posted. The dialog is mounted as long as it is open.
  onClose: (feedback: string | null) => void;
};

export function NewNoteDialog({ ticket, note, isConversationTooLong, finalFocusRef, onClose }: NewNoteDialogProps) {
  const { showToast } = useToast();
  const textRef = useRef<HTMLInputElement>(null);
  const isPostedRef = useRef(false);
  const [isConfirmingClose, setIsConfirmingClose] = useState(false);
  const draft = useNoteDraft({
    ticket,
    note,
    onPosted(feedback) {
      isPostedRef.current = true;
      showToast({ title: "Note posted in Odoo" });
      onClose(feedback);
    },
  });
  const { input } = draft;
  const { blocker } = useLeaveGuard(draft.hasChanges);
  const isLocked = draft.isBusy || draft.isUnclear;

  function handleBack() {
    // The text has to be there for the focus.
    flushSync(input.back);
    textRef.current?.focus();
  }

  function handleOpenChange(isOpen: boolean) {
    // An answer on its way would be lost.
    if (isOpen || draft.isBusy) {
      return;
    }

    if (draft.hasChanges) {
      setIsConfirmingClose(true);
    } else {
      onClose(null);
    }
  }

  return (
    <Dialog open onOpenChange={handleOpenChange}>
      <Dialog.Popup
        size="medium"
        initialFocus={textRef}
        finalFocus={() => (isPostedRef.current ? (finalFocusRef.current ?? true) : true)}
      >
        <Dialog.Header>
          <Dialog.Title>{note ? "Note" : "New note"}</Dialog.Title>
          <Dialog.Close disabled={draft.isBusy} />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {input.contradiction ? (
            <Contradiction text={input.contradiction.contradiction}>
              <NoteVersion text={input.contradiction.text} />
            </Contradiction>
          ) : (
            <TicketInputFields
              input={input}
              label="Text"
              textRef={textRef}
              isLocked={isLocked}
              isConversationTooLong={isConversationTooLong}
            >
              <NoteFiles
                files={draft.files}
                failures={draft.failures}
                isLocked={isLocked}
                onAdd={draft.addFiles}
                onRemove={draft.remove}
              />
            </TicketInputFields>
          )}
        </Dialog.Body>
        {draft.error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(draft.error)}</Alert>
          </Dialog.Error>
        )}
        <InputFooter
          label={draft.isUnclear || draft.error !== null ? "Retry" : "Post"}
          icon={draft.isUnclear || draft.error !== null ? RefreshCwIcon : SendIcon}
          disabled={input.text.trim() === ""}
          isAsking={input.isAsking}
          isBusy={draft.isBusy}
          isStopped={input.contradiction !== null}
          onBack={handleBack}
          onSubmit={() => void draft.post()}
        />
        <DiscardDialog
          open={isConfirmingClose || blocker.state === "blocked"}
          onCancel={() => {
            setIsConfirmingClose(false);
            blocker.reset?.();
          }}
          onDiscard={() => (blocker.state === "blocked" ? blocker.proceed() : onClose(null))}
        />
      </Dialog.Popup>
    </Dialog>
  );
}
