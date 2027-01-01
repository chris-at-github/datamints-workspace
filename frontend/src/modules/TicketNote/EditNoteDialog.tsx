import { SaveIcon } from "lucide-react";
import { useRef, useState } from "react";
import { flushSync } from "react-dom";
import { Alert } from "@/components/Alert/Alert";
import { Dialog } from "@/components/Dialog";
import { Loading } from "@/components/Loading/Loading";
import { useToast } from "@/components/Toast/Toast";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { loadNoteText } from "@/lib/ticket-notes";
import type { TicketKey, TicketMessage } from "@/lib/tickets";
import { useLeaveGuard } from "@/lib/use-leave-guard";
import { useLoad } from "@/lib/use-load";
import { DiscardDialog } from "@/modules/DiscardDialog/DiscardDialog";
import { CONFLICT_HEADINGS, ConflictDialog } from "@/modules/TicketEdit/ConflictDialog";
import { SaveDialog } from "@/modules/TicketEdit/SaveDialog";
import { TextChange } from "@/modules/TicketEdit/TextChange";
import { AiVersion } from "@/modules/TicketInput/AiVersion";
import { Contradiction } from "@/modules/TicketInput/Contradiction";
import { InputFooter } from "@/modules/TicketInput/InputFooter";
import { TicketInputFields } from "@/modules/TicketInput/TicketInputFields";
import { useNoteChange } from "./use-note-change";

export type EditNoteDialogProps = {
  ticket: TicketKey;
  message: TicketMessage;
  isConversationTooLong: boolean;
  // Called with the hints of the AI, or null if nothing was saved. The dialog is mounted as long as it is open.
  onClose: (feedback: string | null) => void;
};

// Changes the text of an own note in Odoo.
export function EditNoteDialog({ ticket, message, isConversationTooLong, onClose }: EditNoteDialogProps) {
  const { showToast } = useToast();
  const { data: loaded, error: loadError } = useLoad(`note-${message.id}`, () => loadNoteText(ticket, message.id));
  const textRef = useRef<HTMLInputElement>(null);
  const [isConfirmingClose, setIsConfirmingClose] = useState(false);
  const change = useNoteChange({
    ticket,
    message,
    loaded,
    onSaved(feedback) {
      showToast({ title: "Saved in Odoo" });
      onClose(feedback);
    },
  });
  const { base, input, loss, conflict } = change;
  const { blocker } = useLeaveGuard(change.hasChanges);
  const hasSecondDialog = loss !== null || conflict !== null;

  function handleBack() {
    // The text has to be there for the focus.
    flushSync(input.back);
    textRef.current?.focus();
  }

  function handleOpenChange(isOpen: boolean) {
    // An answer on its way would be lost.
    if (isOpen || change.isSaving) {
      return;
    }

    if (change.hasChanges) {
      setIsConfirmingClose(true);
    } else {
      onClose(null);
    }
  }

  return (
    <Dialog open onOpenChange={handleOpenChange}>
      <Dialog.Popup size="medium" initialFocus={textRef}>
        <Dialog.Header>
          <Dialog.Title>Edit note</Dialog.Title>
          <Dialog.Close disabled={change.isSaving} />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {loadError ? <Alert variant="error">{ticketErrorMessage(loadError)}</Alert> : null}
          {!base && !loadError && <Loading>Loading note …</Loading>}
          {base?.text === null && <Alert variant="warning">The note is too long to be edited here.</Alert>}
          {input.contradiction && (
            <Contradiction text={input.contradiction.contradiction}>
              <AiVersion text={input.contradiction.text} />
            </Contradiction>
          )}
          {typeof base?.text === "string" && !input.contradiction && (
            <TicketInputFields
              input={input}
              label="Text"
              textRef={textRef}
              isLocked={change.isSaving}
              isConversationTooLong={isConversationTooLong}
            />
          )}
        </Dialog.Body>
        {change.error !== null && !hasSecondDialog && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(change.error)}</Alert>
          </Dialog.Error>
        )}
        <InputFooter
          label="Save"
          icon={SaveIcon}
          disabled={!change.canSubmit}
          isAsking={input.isAsking}
          isBusy={change.isSaving}
          isStopped={input.contradiction !== null}
          onBack={handleBack}
          onSubmit={() => void change.submit()}
        />
        <SaveDialog
          open={loss !== null}
          isSaving={change.isSaving}
          error={change.error}
          onClose={change.close}
          onSave={() => loss && void change.confirm(loss)}
        >
          {loss && <TextChange label="Note" before={loss.version.text} after={loss.text} losses={loss.version.losses} />}
        </SaveDialog>
        <ConflictDialog
          open={conflict !== null}
          isRepeated={conflict?.isRepeated ?? false}
          isSaving={change.isSaving}
          error={change.error}
          onClose={change.close}
          onReload={change.reload}
          onOverwrite={() => conflict && void change.confirm(conflict)}
        >
          {conflict && (
            <TextChange
              label="Note"
              before={conflict.version.text}
              after={conflict.text}
              losses={conflict.version.losses}
              headings={CONFLICT_HEADINGS}
            />
          )}
        </ConflictDialog>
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
