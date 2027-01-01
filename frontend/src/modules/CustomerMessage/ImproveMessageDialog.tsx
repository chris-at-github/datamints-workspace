import { ArrowLeftIcon, CheckIcon, SparklesIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Field, fieldLabelHintClassName } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { type MessageSuggestion, suggestMessage } from "@/lib/customer-messages";
import { MAX_INSTRUCTION_LENGTH } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { TicketKey } from "@/lib/tickets";
import { TextChange } from "@/modules/TicketEdit/TextChange";
import styles from "./CustomerMessage.module.css";

export type ImproveMessageDialogProps = {
  ticket: TicketKey;
  text: string;
  // Names of the files that go with the message.
  files: string[];
  isConversationTooLong: boolean;
  onApply: (suggestion: MessageSuggestion) => void;
  // The dialog is mounted as long as it is open.
  onClose: () => void;
};

// Shows what the AI would change, the draft stays as it is until "Apply".
export function ImproveMessageDialog({ ticket, text, files, isConversationTooLong, onApply, onClose }: ImproveMessageDialogProps) {
  const [instruction, setInstruction] = useState("");
  const [suggestion, setSuggestion] = useState<MessageSuggestion | null>(null);
  const [isAsking, setIsAsking] = useState(false);
  const [error, setError] = useState<unknown>(null);
  // The ref is typed by Field.Control, the element is the text area.
  const instructionRef = useRef<HTMLInputElement>(null);
  const resultRef = useRef<HTMLDivElement>(null);

  // The button that had the focus is gone.
  useEffect(() => {
    if (suggestion) {
      resultRef.current?.focus();
    }
  }, [suggestion]);

  async function improve() {
    setIsAsking(true);
    setError(null);

    try {
      setSuggestion(await suggestMessage(ticket, { text, instruction, files }));
    } catch (reason) {
      setError(reason);
    }

    setIsAsking(false);
  }

  return (
    <Dialog open onOpenChange={(isOpen) => !isOpen && !isAsking && onClose()}>
      <Dialog.Popup size={suggestion ? "default" : "medium"} initialFocus={instructionRef}>
        <Dialog.Header>
          <Dialog.Title>Improve message</Dialog.Title>
          <Dialog.Close disabled={isAsking} />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {suggestion ? (
            <div ref={resultRef} className={styles.fields} role="group" aria-label="Version of the AI" tabIndex={-1}>
              {suggestion.contradiction && (
                <Alert variant="warning" role="alert" className={styles.message}>
                  {suggestion.contradiction}
                </Alert>
              )}
              {suggestion.feedback && <Alert className={styles.message}>{suggestion.feedback}</Alert>}
              {suggestion.text.trim() === text.trim() ? (
                <EmptyState>The AI would change nothing.</EmptyState>
              ) : (
                <TextChange label="Message" before={text} after={suggestion.text} />
              )}
            </div>
          ) : (
            <div className={styles.fields}>
              <Field>
                <Field.Label>
                  Instruction <span className={fieldLabelHintClassName}>optional</span>
                </Field.Label>
                <Field.Textarea
                  ref={instructionRef}
                  lang="de"
                  isCompact
                  rows={3}
                  maxLength={MAX_INSTRUCTION_LENGTH}
                  readOnly={isAsking}
                  value={instruction}
                  onValueChange={setInstruction}
                />
              </Field>
              {isConversationTooLong && <Alert>The conversation is long. The AI does not get the oldest messages.</Alert>}
            </div>
          )}
        </Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <Dialog.Footer>
          {isAsking && (
            <Dialog.FooterStart>
              <Loading>Improving the text …</Loading>
            </Dialog.FooterStart>
          )}
          {suggestion ? (
            <>
              <Button icon={ArrowLeftIcon} onClick={() => setSuggestion(null)}>
                Back
              </Button>
              <Button variant="primary" icon={CheckIcon} onClick={() => onApply(suggestion)}>
                {suggestion.contradiction ? "Apply anyway" : "Apply"}
              </Button>
            </>
          ) : (
            <Button variant="primary" icon={SparklesIcon} isLoading={isAsking} onClick={() => void improve()}>
              Improve
            </Button>
          )}
        </Dialog.Footer>
      </Dialog.Popup>
    </Dialog>
  );
}
