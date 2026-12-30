import { SparklesIcon, Undo2Icon } from "lucide-react";
import { useEffect, useId, useRef, useState } from "react";
import { ActionBar, ActionBarNote, ActionBarSpacer } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { Composer, ComposerHeader } from "@/components/Composer/Composer";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { MAX_INSTRUCTION_LENGTH, type TicketDraft } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import styles from "./TicketDraft.module.css";
import type { PreparationRun, usePreparation } from "./use-preparation";

const PROGRESS: Record<PreparationRun, string> = {
  prepare: "Preparing the draft …",
  refine: "Refining the draft …",
  undo: "Restoring the previous texts …",
};

export type DraftPreparationProps = {
  draft: TicketDraft;
  // E.g. while the ticket is being created.
  isDisabled: boolean;
  preparation: ReturnType<typeof usePreparation>;
};

// Lets the AI structure and refine the texts, and shows its notes for the author.
export function DraftPreparation({ draft, isDisabled, preparation }: DraftPreparationProps) {
  const { run, error, isConfirmingUndo, setIsConfirmingUndo, prepare, refine, undo } = preparation;
  const [instruction, setInstruction] = useState("");
  const headingId = useId();
  const undoRef = useRef<HTMLButtonElement>(null);
  const composerRef = useRef<HTMLDivElement>(null);
  const wasRunningRef = useRef(false);
  const isLocked = isDisabled || run !== null;
  const hasText = draft.rawText.trim() !== "" || draft.description.trim() !== "";
  const feedback = draft.aiFeedback || (draft.canUndoAi ? "No open points." : "");

  // The button that had the focus was disabled during the run, so the browser took the focus away.
  useEffect(() => {
    const hasEnded = wasRunningRef.current && run === null;
    wasRunningRef.current = run !== null;

    if (hasEnded && (error !== null || document.activeElement === document.body)) {
      // Only an error scrolls into view.
      composerRef.current?.focus({ preventScroll: error === null });
    }
  }, [run, error]);

  async function handleRefine() {
    if (await refine(instruction)) {
      setInstruction("");
    }
  }

  return (
    <Section aria-labelledby={headingId}>
      <Panel>
        <ComposerHeader>
          <SectionHeading id={headingId}>AI preparation</SectionHeading>
        </ComposerHeader>
        <Composer ref={composerRef} role="group" aria-labelledby={headingId} tabIndex={-1}>
          {run && <Loading>{PROGRESS[run]}</Loading>}
          {!run && feedback && (
            <p className={styles.feedback} lang={draft.aiFeedback ? "de" : undefined}>
              {feedback}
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
              onValueChange={setInstruction}
            />
          </Field>
          <ActionBar isStatic>
            <Button
              icon={SparklesIcon}
              isLoading={run === "prepare"}
              disabled={isLocked || !hasText}
              aria-describedby={`${headingId}-note`}
              onClick={() => void prepare()}
            >
              Prepare with AI
            </Button>
            <Button
              isLoading={run === "refine"}
              disabled={isLocked || instruction.trim() === ""}
              onClick={() => void handleRefine()}
            >
              Refine
            </Button>
            <ActionBarNote id={`${headingId}-note`}>{hasText ? "" : "Raw text or description missing"}</ActionBarNote>
            {draft.canUndoAi && (
              <>
                <ActionBarSpacer />
                <Button
                  ref={undoRef}
                  variant="ghost"
                  icon={Undo2Icon}
                  isLoading={run === "undo"}
                  disabled={isLocked}
                  onClick={() => void undo()}
                >
                  Undo AI change
                </Button>
              </>
            )}
          </ActionBar>
        </Composer>
      </Panel>
      <AlertDialog open={isConfirmingUndo} onOpenChange={setIsConfirmingUndo}>
        <AlertDialog.Popup finalFocus={undoRef}>
          <AlertDialog.Header>
            <AlertDialog.Title>Undo the AI change?</AlertDialog.Title>
            <AlertDialog.Description>Your changes since then will be lost.</AlertDialog.Description>
            <AlertDialog.Close />
          </AlertDialog.Header>
          <AlertDialog.Footer>
            <AlertDialog.Close>Cancel</AlertDialog.Close>
            <AlertDialog.Close render={<Button variant="danger" icon={Undo2Icon} />} onClick={() => void undo(true)}>
              Undo
            </AlertDialog.Close>
          </AlertDialog.Footer>
        </AlertDialog.Popup>
      </AlertDialog>
    </Section>
  );
}
