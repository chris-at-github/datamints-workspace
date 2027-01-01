import { PlusIcon } from "lucide-react";
import { type RefObject, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { Alert } from "@/components/Alert/Alert";
import { Dialog } from "@/components/Dialog";
import { ApiError } from "@/lib/api";
import { createMessage, type CustomerMessage, type MessageSuggestion, suggestMessage } from "@/lib/customer-messages";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { TicketKey } from "@/lib/tickets";
import { useLeaveGuard } from "@/lib/use-leave-guard";
import { DiscardDialog } from "@/modules/DiscardDialog/DiscardDialog";
import { AiVersion } from "@/modules/TicketInput/AiVersion";
import { Contradiction } from "@/modules/TicketInput/Contradiction";
import { InputFooter } from "@/modules/TicketInput/InputFooter";
import { TicketInputFields } from "@/modules/TicketInput/TicketInputFields";
import { useAiInput } from "@/modules/TicketInput/use-ai-input";

export type NewMessageDialogProps = {
  ticket: TicketKey;
  isConversationTooLong: boolean;
  // Gets the focus afterwards, the button that opened the dialog is gone then.
  finalFocusRef: RefObject<HTMLElement | null>;
  onCreated: (message: CustomerMessage, feedback: string) => void;
  // The dialog is mounted as long as it is open.
  onClose: () => void;
};

// Writes a draft. It stays in the workspace until the user sends it from the ticket page.
export function NewMessageDialog({ ticket, isConversationTooLong, finalFocusRef, onCreated, onClose }: NewMessageDialogProps) {
  const input = useAiInput<MessageSuggestion>();
  const textRef = useRef<HTMLInputElement>(null);
  const isCreatedRef = useRef(false);
  const [isBusy, setIsBusy] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [isConfirmingClose, setIsConfirmingClose] = useState(false);
  const hasChanges = input.text !== "" || input.instruction !== "";
  const { blocker } = useLeaveGuard(hasChanges);

  async function create() {
    setIsBusy(true);
    setError(null);
    let answer: MessageSuggestion | null = null;

    try {
      if (input.usesAi) {
        answer = await input.ask(() => suggestMessage(ticket, { text: input.text, instruction: input.instruction, files: [] }));
      }

      // Without an answer the author has to decide about a contradiction first.
      if (!input.usesAi || answer) {
        const message = await createMessage(ticket, {
          text: (answer?.text ?? input.text).trim(),
          proposedStage: answer?.proposedStage ?? null,
        });
        isCreatedRef.current = true;
        onCreated(message, answer?.feedback ?? "");

        return;
      }
    } catch (reason) {
      // The author can only correct the text of the AI if it is in the field.
      if (answer && reason instanceof ApiError && reason.code === "message_format") {
        input.setText(answer.text);
        input.setUsesAi(false);
      }

      setError(reason);
    }

    setIsBusy(false);
  }

  function handleBack() {
    // The text has to be there for the focus.
    flushSync(input.back);
    textRef.current?.focus();
  }

  function handleOpenChange(isOpen: boolean) {
    // An answer on its way would be lost.
    if (isOpen || isBusy) {
      return;
    }

    if (hasChanges) {
      setIsConfirmingClose(true);
    } else {
      onClose();
    }
  }

  return (
    <Dialog open onOpenChange={handleOpenChange}>
      <Dialog.Popup
        size="medium"
        initialFocus={textRef}
        finalFocus={() => (isCreatedRef.current ? (finalFocusRef.current ?? true) : true)}
      >
        <Dialog.Header>
          <Dialog.Title>New message</Dialog.Title>
          <Dialog.Close disabled={isBusy} />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {input.contradiction ? (
            <Contradiction text={input.contradiction.contradiction}>
              <AiVersion text={input.contradiction.text} />
            </Contradiction>
          ) : (
            <TicketInputFields
              input={input}
              label="Text"
              textRef={textRef}
              isLocked={isBusy}
              isConversationTooLong={isConversationTooLong}
            />
          )}
        </Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <InputFooter
          label="Create draft"
          icon={PlusIcon}
          disabled={input.text.trim() === ""}
          isAsking={input.isAsking}
          isBusy={isBusy}
          isStopped={input.contradiction !== null}
          onBack={handleBack}
          onSubmit={() => void create()}
        />
        <DiscardDialog
          open={isConfirmingClose || blocker.state === "blocked"}
          description="The message is not saved."
          onCancel={() => {
            setIsConfirmingClose(false);
            blocker.reset?.();
          }}
          onDiscard={() => (blocker.state === "blocked" ? blocker.proceed() : onClose())}
        />
      </Dialog.Popup>
    </Dialog>
  );
}
