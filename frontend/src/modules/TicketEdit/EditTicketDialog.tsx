import { SaveIcon } from "lucide-react";
import { useRef, useState } from "react";
import { flushSync } from "react-dom";
import { Alert } from "@/components/Alert/Alert";
import { Dialog } from "@/components/Dialog";
import { Segmented } from "@/components/Segmented/Segmented";
import { useToast } from "@/components/Toast/Toast";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import {
  type DescriptionField,
  loadRevisions,
  restoreRevision,
  TEXT_LABELS,
  type TextField,
  type TicketRevision,
  type TicketTexts,
} from "@/lib/ticket-texts";
import type { TicketKey } from "@/lib/tickets";
import { useLeaveGuard } from "@/lib/use-leave-guard";
import { DiscardDialog } from "@/modules/DiscardDialog/DiscardDialog";
import { Contradiction } from "@/modules/TicketInput/Contradiction";
import { InputFooter } from "@/modules/TicketInput/InputFooter";
import { TicketInputFields } from "@/modules/TicketInput/TicketInputFields";
import { CONFLICT_HEADINGS, ConflictDialog } from "./ConflictDialog";
import { SaveDialog } from "./SaveDialog";
import { TextChange } from "./TextChange";
import { getPendingFields, toPendingAnswer, useDescriptionChange } from "./use-description-change";

const FIELDS: { value: DescriptionField; label: string }[] = [
  { value: "description", label: TEXT_LABELS.description },
  { value: "internalDescription", label: TEXT_LABELS.internalDescription },
];

export type EditTicketDialogProps = {
  ticket: TicketKey;
  isConversationTooLong: boolean;
  // Odoo has other texts now, also after "Undo".
  onChange: () => void;
  // Called with the hints of the AI, or null if nothing was written. The dialog is mounted as long as it is open.
  onClose: (feedback: string | null) => void;
};

// Adds a text to one of the descriptions of a ticket.
export function EditTicketDialog({ ticket, isConversationTooLong, onChange, onClose }: EditTicketDialogProps) {
  const { showToast, closeToast } = useToast();
  const textRef = useRef<HTMLInputElement>(null);
  const [isConfirmingClose, setIsConfirmingClose] = useState(false);

  async function undo(revision: TicketRevision) {
    try {
      // Refused if somebody else changed the text since.
      await restoreRevision(ticket, revision.id, Object.fromEntries(revision.texts.map(({ field, writtenHash }) => [field, writtenHash])));
      showToast({ title: "Change undone" });
      onChange();
    } catch (reason) {
      showToast({ type: "error", title: "Not undone", description: ticketErrorMessage(reason) });
    }
  }

  async function handleSaved(feedback: string) {
    onChange();
    onClose(feedback);

    // Without it "Recent changes" is still there.
    const revision = await loadRevisions(ticket).then(
      ([latest]) => latest,
      () => undefined,
    );
    const canUndo = revision?.texts.every(({ writtenHash }) => writtenHash !== null);

    const id = showToast({
      title: "Saved in Odoo",
      action:
        revision && canUndo
          ? {
              children: "Undo",
              onClick() {
                closeToast(id);
                void undo(revision);
              },
            }
          : undefined,
    });
  }

  const change = useDescriptionChange({ ticket, onSaved: (feedback) => void handleSaved(feedback) });
  const { field, input, comparison, conflict } = change;
  const hasChanges = input.text.trim() !== "" || input.instruction.trim() !== "";
  const { blocker } = useLeaveGuard(hasChanges);
  const hasSecondDialog = comparison !== null || conflict !== null;

  function handleBack() {
    // The text has to be there for the focus.
    flushSync(input.back);
    textRef.current?.focus();
  }

  function handleOpenChange(isOpen: boolean) {
    // An answer on its way would be lost.
    if (isOpen || change.isBusy) {
      return;
    }

    if (hasChanges) {
      setIsConfirmingClose(true);
    } else {
      onClose(null);
    }
  }

  return (
    <Dialog open onOpenChange={handleOpenChange}>
      <Dialog.Popup size="medium" initialFocus={textRef}>
        <Dialog.Header>
          <Dialog.Title>Edit</Dialog.Title>
          <Dialog.Close disabled={change.isBusy} />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {input.contradiction ? (
            <Contradiction text={input.contradiction.contradiction}>
              <Changes pending={toPendingAnswer(input.contradiction, field)} />
            </Contradiction>
          ) : (
            <>
              <Segmented
                aria-label="Text to change"
                options={FIELDS}
                value={field}
                disabled={change.isBusy}
                onValueChange={change.setField}
              />
              <TicketInputFields
                input={input}
                label="Text"
                textRef={textRef}
                isLocked={change.isBusy}
                isConversationTooLong={isConversationTooLong}
              />
            </>
          )}
          {change.unchanged && <Alert role="status">Nothing to change. {change.unchanged.feedback}</Alert>}
        </Dialog.Body>
        {change.error !== null && !hasSecondDialog && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(change.error)}</Alert>
          </Dialog.Error>
        )}
        <InputFooter
          label="Apply"
          icon={SaveIcon}
          disabled={!change.canSubmit}
          isAsking={input.isAsking}
          isBusy={change.isBusy}
          isStopped={input.contradiction !== null}
          onBack={handleBack}
          onSubmit={() => void change.submit()}
        />
        <SaveDialog
          open={comparison !== null}
          isSaving={change.isBusy}
          error={change.error}
          onClose={change.close}
          onSave={() => comparison && void change.confirm(comparison)}
        >
          {comparison && <Changes pending={comparison} />}
        </SaveDialog>
        <ConflictDialog
          open={conflict !== null}
          isRepeated={conflict?.isRepeated ?? false}
          isSaving={change.isBusy}
          error={change.error}
          onClose={change.close}
          reloadLabel="Start again"
          onReload={() => void change.startAgain()}
          onOverwrite={() => conflict && void change.confirm(conflict)}
        >
          {conflict && <Changes pending={conflict} headings={CONFLICT_HEADINGS} />}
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

type ChangesProps = {
  pending: { texts: Partial<Record<TextField, string>>; version: TicketTexts };
  headings?: typeof CONFLICT_HEADINGS;
};

function Changes({ pending, headings }: ChangesProps) {
  return getPendingFields(pending).map((name) => (
    <TextChange
      key={name}
      label={TEXT_LABELS[name]}
      before={pending.version[name].text}
      after={pending.texts[name] ?? ""}
      losses={pending.version[name].losses}
      headings={headings}
    />
  ));
}
