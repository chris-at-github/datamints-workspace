import { SparklesIcon } from "lucide-react";
import { useId, useState } from "react";
import { ActionBarNote } from "@/components/ActionBar/ActionBar";
import { Button } from "@/components/Button";
import type { TicketDraft } from "@/lib/ticket-drafts";
import { AiPanel } from "@/modules/AiPanel/AiPanel";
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
  const noteId = useId();
  const isLocked = isDisabled || run !== null;
  const hasText = draft.rawText.trim() !== "" || draft.description.trim() !== "";

  async function handleRefine() {
    if (await refine(instruction)) {
      setInstruction("");
    }
  }

  return (
    <AiPanel
      heading="AI preparation"
      progress={run && PROGRESS[run]}
      feedback={draft.aiFeedback}
      error={error}
      instruction={instruction}
      onInstructionChange={setInstruction}
      isLocked={isLocked}
      undoable={draft.undoable}
      isUndoing={run === "undo"}
      onUndo={(discardChanges) => void undo(discardChanges)}
      isConfirmingUndo={isConfirmingUndo}
      onConfirmingUndoChange={setIsConfirmingUndo}
    >
      <Button
        icon={SparklesIcon}
        isLoading={run === "prepare"}
        disabled={isLocked || !hasText}
        aria-describedby={noteId}
        onClick={() => void prepare()}
      >
        Prepare with AI
      </Button>
      <Button isLoading={run === "refine"} disabled={isLocked || instruction.trim() === ""} onClick={() => void handleRefine()}>
        Refine
      </Button>
      <ActionBarNote id={noteId}>{hasText ? "" : "Raw text or description missing"}</ActionBarNote>
    </AiPanel>
  );
}
