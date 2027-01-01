import { useEffect, useEffectEvent, useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router";
import { useToast } from "@/components/Toast/Toast";
import { ApiError } from "@/lib/api";
import { loadDraft, prepareDraft, type TicketDraft, undoPreparation } from "@/lib/ticket-drafts";

export type PreparationRun = "prepare" | "refine" | "undo";

// Navigation state that starts the preparation when the draft opens. Not in the URL, so a copied link
// never starts a run.
export const PREPARE_ON_OPEN = { prepare: true };

const TOASTS: Record<PreparationRun, string> = {
  prepare: "Draft prepared",
  refine: "Draft refined",
  undo: "Change undone",
};

// The draft in the database is another one than on the page.
const ERRORS_OF_OTHER_DRAFT = ["draft_changed", "draft_outdated", "draft_locked", "nothing_to_undo"];

type PreparationOptions = {
  draft: TicketDraft;
  // Saves open changes first; fails if that is not possible, which the page shows.
  saveTexts: () => Promise<void>;
  replaceTexts: (draft: TicketDraft) => void;
  // The current draft, after saving also before the page renders again.
  getDraft: () => TicketDraft;
};

// Runs of the AI on a draft. The page locks its fields as long as there is a run.
export function usePreparation({ draft, saveTexts, replaceTexts, getDraft }: PreparationOptions) {
  const { showToast } = useToast();
  const navigate = useNavigate();
  const { state } = useLocation();
  const [run, setRun] = useState<PreparationRun | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [isConfirmingUndo, setIsConfirmingUndo] = useState(false);
  const hasStartedRef = useRef(false);

  // True if it succeeded.
  async function start(name: PreparationRun, action: () => Promise<TicketDraft>): Promise<boolean> {
    setRun(name);
    setError(null);

    try {
      await saveTexts();
    } catch {
      setRun(null);

      return false;
    }

    try {
      replaceTexts(await action());
      showToast({ title: TOASTS[name] });

      return true;
    } catch (reason) {
      const code = reason instanceof ApiError ? (reason.code ?? "") : "";

      if (code === "changed_since_ai") {
        setIsConfirmingUndo(true);

        return false;
      }

      if (ERRORS_OF_OTHER_DRAFT.includes(code)) {
        // If that fails, too, the message about the run is enough.
        await loadDraft(draft.id).then(replaceTexts, () => undefined);
      }

      setError(reason);

      return false;
    } finally {
      setRun(null);
    }
  }

  const prepare = () => start("prepare", () => prepareDraft(getDraft()));

  // The state leaves the history first, so a reload does not start a second run.
  const startOnOpen = useEffectEvent(() => {
    void navigate(".", { replace: true, state: null });
    void prepare();
  });

  const isWanted = (state as typeof PREPARE_ON_OPEN | null)?.prepare === true && draft.state === "open";

  // The ref keeps the double effect of the strict mode from running it twice.
  useEffect(() => {
    if (isWanted && !hasStartedRef.current) {
      hasStartedRef.current = true;
      startOnOpen();
    }
  }, [isWanted]);

  return {
    run,
    error,
    isConfirmingUndo,
    setIsConfirmingUndo,
    prepare,
    refine: (instruction: string) => start("refine", () => prepareDraft(getDraft(), instruction)),
    undo: (discardChanges = false) => start("undo", () => undoPreparation(getDraft(), discardChanges)),
  };
}
