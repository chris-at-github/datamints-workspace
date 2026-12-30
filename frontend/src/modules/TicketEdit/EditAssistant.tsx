import { SparklesIcon } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/Button";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { useToast } from "@/components/Toast/Toast";
import type { DraftTexts } from "@/lib/ticket-drafts";
import { suggestTexts, TEXT_FIELDS } from "@/lib/ticket-texts";
import type { TicketKey } from "@/lib/tickets";
import { AiPanel } from "@/modules/AiPanel/AiPanel";

type Run = { before: DraftTexts; after: DraftTexts; previousFeedback: string };

export type EditAssistantProps = {
  ticket: TicketKey;
  edits: DraftTexts;
  onReplace: (texts: DraftTexts) => void;
  isRunning: boolean;
  // The editor locks its fields during a run.
  onRunningChange: (isRunning: boolean) => void;
};

const areEqual = (first: DraftTexts, second: DraftTexts) => TEXT_FIELDS.every((field) => first[field] === second[field]);

// Lets the AI change the texts in the editor. Nothing is stored, so leaving the page discards its answer.
export function EditAssistant({ ticket, edits, onReplace, isRunning, onRunningChange }: EditAssistantProps) {
  const { showToast } = useToast();
  const [instruction, setInstruction] = useState("");
  const [includeConversation, setIncludeConversation] = useState(false);
  // The last run, null if there is nothing to undo.
  const [run, setRun] = useState<Run | null>(null);
  const [feedback, setFeedback] = useState("");
  const [error, setError] = useState<unknown>(null);
  const [isConfirmingUndo, setIsConfirmingUndo] = useState(false);

  async function refine() {
    onRunningChange(true);
    setError(null);

    try {
      const answer = await suggestTexts(ticket, { ...edits, instruction, includeConversation });

      onReplace(answer.texts);
      setRun({ before: edits, after: answer.texts, previousFeedback: feedback });
      setFeedback(answer.feedback);
      setInstruction("");
      showToast({ title: "Texts refined" });
    } catch (reason) {
      setError(reason);
    }

    onRunningChange(false);
  }

  function undo(discardChanges = false) {
    if (!run) {
      return;
    }

    if (!discardChanges && !areEqual(edits, run.after)) {
      setIsConfirmingUndo(true);

      return;
    }

    onReplace(run.before);
    setFeedback(run.previousFeedback);
    setRun(null);
    showToast({ title: "AI change undone" });
  }

  return (
    <AiPanel
      heading="AI"
      progress={isRunning ? "Refining the texts …" : null}
      feedback={feedback}
      error={error}
      instruction={instruction}
      onInstructionChange={setInstruction}
      isLocked={isRunning}
      options={
        <CheckboxField checked={includeConversation} disabled={isRunning} onCheckedChange={setIncludeConversation}>
          Include conversation
        </CheckboxField>
      }
      canUndo={run !== null}
      onUndo={undo}
      isConfirmingUndo={isConfirmingUndo}
      onConfirmingUndoChange={setIsConfirmingUndo}
    >
      <Button
        icon={SparklesIcon}
        isLoading={isRunning}
        disabled={isRunning || instruction.trim() === ""}
        onClick={() => void refine()}
      >
        Refine
      </Button>
    </AiPanel>
  );
}
