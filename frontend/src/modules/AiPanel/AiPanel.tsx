import { Undo2Icon } from "lucide-react";
import { type ReactNode, useEffect, useId, useRef } from "react";
import { ActionBar, ActionBarSpacer } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { Composer, ComposerHeader } from "@/components/Composer/Composer";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { type DraftEditor, MAX_INSTRUCTION_LENGTH } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import styles from "./AiPanel.module.css";

export type AiPanelProps = {
  heading: string;
  // What is running, null if nothing is.
  progress: string | null;
  // Notes of the AI for the author.
  feedback: string;
  error: unknown;
  instruction: string;
  onInstructionChange: (instruction: string) => void;
  // During a run, or if the texts cannot be changed for another reason.
  isLocked: boolean;
  // Below the instruction, e.g. a checkbox.
  options?: ReactNode;
  // The buttons that start a run.
  children: ReactNode;
  // Whose last change can be undone.
  undoable: DraftEditor | null;
  isUndoing?: boolean;
  onUndo: (discardChanges?: boolean) => void;
  // Asks before an undo discards changes made by hand.
  isConfirmingUndo: boolean;
  onConfirmingUndoChange: (isConfirming: boolean) => void;
};

// Lets the AI change texts with an instruction, and shows its notes.
export function AiPanel({
  heading,
  progress,
  feedback,
  error,
  instruction,
  onInstructionChange,
  isLocked,
  options,
  children,
  undoable,
  isUndoing,
  onUndo,
  isConfirmingUndo,
  onConfirmingUndoChange,
}: AiPanelProps) {
  const headingId = useId();
  const undoRef = useRef<HTMLButtonElement>(null);
  const composerRef = useRef<HTMLDivElement>(null);
  const wasRunningRef = useRef(false);
  const canUndo = undoable !== null;
  const hadUndoRef = useRef(canUndo);
  const isRunning = progress !== null;
  const shownFeedback = feedback || (undoable === "ai" ? "No open points." : "");

  // The button that had the focus was disabled during the run, so the browser took the focus away.
  useEffect(() => {
    const hasEnded = wasRunningRef.current && !isRunning;
    wasRunningRef.current = isRunning;

    if (hasEnded && (error !== null || document.activeElement === document.body)) {
      // Only an error scrolls into view.
      composerRef.current?.focus({ preventScroll: error === null });
    }
  }, [isRunning, error]);

  // An undo without a run removes its own button.
  useEffect(() => {
    if (!canUndo && document.activeElement === document.body && hadUndoRef.current) {
      composerRef.current?.focus({ preventScroll: true });
    }

    hadUndoRef.current = canUndo;
  }, [canUndo]);

  return (
    <Section aria-labelledby={headingId}>
      <Panel>
        <ComposerHeader>
          <SectionHeading id={headingId}>{heading}</SectionHeading>
        </ComposerHeader>
        <Composer ref={composerRef} role="group" aria-labelledby={headingId} tabIndex={-1}>
          {isRunning && <Loading>{progress}</Loading>}
          {!isRunning && shownFeedback && (
            <p className={styles.feedback} lang={feedback ? "de" : undefined}>
              {shownFeedback}
            </p>
          )}
          {error !== null && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
          <Field>
            <Field.Label>Instruction</Field.Label>
            <Field.Textarea
              lang="de"
              isCompact
              rows={2}
              maxLength={MAX_INSTRUCTION_LENGTH}
              readOnly={isLocked}
              value={instruction}
              onValueChange={onInstructionChange}
            />
          </Field>
          {options}
          <ActionBar isStatic>
            {children}
            {canUndo && (
              <>
                <ActionBarSpacer />
                <Button
                  ref={undoRef}
                  variant="ghost"
                  icon={Undo2Icon}
                  isLoading={isUndoing}
                  disabled={isLocked}
                  onClick={() => onUndo()}
                >
                  {undoable === "assistant" ? "Undo change by Claude" : "Undo AI change"}
                </Button>
              </>
            )}
          </ActionBar>
        </Composer>
      </Panel>
      <AlertDialog open={isConfirmingUndo} onOpenChange={onConfirmingUndoChange}>
        {/* Without the button the first field of the group gets the focus. */}
        <AlertDialog.Popup finalFocus={() => undoRef.current ?? composerRef.current}>
          <AlertDialog.Header>
            <AlertDialog.Title>{undoable === "assistant" ? "Undo the change by Claude?" : "Undo the AI change?"}</AlertDialog.Title>
            <AlertDialog.Description>Your changes since then will be lost.</AlertDialog.Description>
            <AlertDialog.Close />
          </AlertDialog.Header>
          <AlertDialog.Footer>
            <AlertDialog.Close>Cancel</AlertDialog.Close>
            <AlertDialog.Close render={<Button variant="danger" icon={Undo2Icon} />} onClick={() => onUndo(true)}>
              Undo
            </AlertDialog.Close>
          </AlertDialog.Footer>
        </AlertDialog.Popup>
      </AlertDialog>
    </Section>
  );
}
