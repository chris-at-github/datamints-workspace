import { useEffect, useEffectEvent, useRef, useState } from "react";
import { useBlocker } from "react-router";
import { ApiError } from "@/lib/api";
import { changeDraft, type DraftChange, type DraftTexts, loadDraft, type TicketDraft } from "@/lib/ticket-drafts";

const isOutdatedError = (error: unknown) => error instanceof ApiError && error.code === "draft_outdated";

type Edits = Partial<DraftTexts>;

// A draft whose texts save themselves. Texts that are not saved yet lie over the draft of the API, so
// an answer never overwrites what was typed in the meantime.
export function useDraft(initialDraft: TicketDraft) {
  const [draft, setDraft] = useState(initialDraft);
  const [edits, setEdits] = useState<Edits>({});
  const [error, setError] = useState<unknown>(null);
  // The current values for handlers that run after a save.
  const draftRef = useRef(initialDraft);
  const editsRef = useRef<Edits>({});
  // One save after another, so an older answer cannot replace a newer one.
  const queueRef = useRef<Promise<void>>(Promise.resolve());
  const savesRef = useRef(0);
  const mayLeaveRef = useRef(false);
  // Another browser tab or Claude changed the draft. Nothing is saved until the user has decided.
  const conflictRef = useRef<unknown>(null);

  function replaceDraft(next: TicketDraft) {
    draftRef.current = next;
    setDraft(next);
  }

  function replaceEdits(next: Edits) {
    editsRef.current = next;
    setEdits(next);
  }

  // For new texts from the API, e.g. of the AI. An edit could still lie over them, even one that was
  // typed back to the saved text.
  function replaceTexts(next: TicketDraft) {
    replaceDraft(next);
    replaceEdits({});
  }

  function edit(field: keyof DraftTexts, value: string) {
    mayLeaveRef.current = false;
    replaceEdits({ ...editsRef.current, [field]: value });
  }

  async function send(change: DraftChange) {
    if (conflictRef.current !== null) {
      throw conflictRef.current;
    }

    setError(null);
    savesRef.current += 1;

    try {
      const saved = await changeDraft(draftRef.current, change);
      const sent: Record<string, unknown> = change;

      replaceDraft(saved);
      // A text that was changed again since stays an edit.
      replaceEdits(Object.fromEntries(Object.entries(editsRef.current).filter(([field, value]) => sent[field] !== value)));
    } catch (reason) {
      conflictRef.current = isOutdatedError(reason) ? reason : null;
      setError(reason);
      throw reason;
    } finally {
      savesRef.current -= 1;
    }
  }

  // Fails if the change could not be saved; the error is shown by the page.
  function save(change: DraftChange): Promise<void> {
    const saving = queueRef.current.then(() => send(change));
    queueRef.current = saving.catch(() => undefined);

    return saving;
  }

  function getChangedTexts(): Edits {
    return Object.fromEntries(
      Object.entries(editsRef.current).filter(([field, value]) => value !== draftRef.current[field as keyof DraftTexts]),
    );
  }

  // Takes over the version of the API. What was typed only stays if the user wants it, in its own fields.
  async function resolveConflict(keepsEdits: boolean): Promise<TicketDraft | null> {
    await queueRef.current;

    try {
      const current = await loadDraft(draftRef.current.id);
      conflictRef.current = null;
      setError(null);

      if (keepsEdits) {
        // Without fields that were typed back, they would win over the other version.
        replaceEdits(getChangedTexts());
        replaceDraft(current);
        // A new conflict shows like the first one.
        await saveTexts().catch(() => undefined);
      } else {
        replaceTexts(current);
      }

      return current;
    } catch (reason) {
      conflictRef.current = null;
      setError(reason);

      return null;
    }
  }

  // Waits for running saves and saves what is left.
  async function saveTexts(): Promise<void> {
    await queueRef.current;
    const changed = getChangedTexts();

    if (Object.keys(changed).length > 0) {
      await save(changed);
    }
  }

  // The page saves before it is left. If that fails, it stays once to show the error.
  const blocker = useBlocker(
    () => !mayLeaveRef.current && (savesRef.current > 0 || Object.keys(getChangedTexts()).length > 0),
  );

  const saveAndLeave = useEffectEvent(() => {
    saveTexts().then(
      () => blocker.proceed?.(),
      () => {
        mayLeaveRef.current = true;
        blocker.reset?.();
      },
    );
  });

  // Once for every blocked navigation.
  useEffect(() => {
    if (blocker.state === "blocked") {
      saveAndLeave();
    }
  }, [blocker.state]);

  return {
    draft: { ...draft, ...edits },
    error,
    isOutdated: isOutdatedError(error),
    // Whether there are texts the user could lose.
    hasEdits: Object.entries(edits).some(([field, value]) => value !== draft[field as keyof DraftTexts]),
    getDraft: () => draftRef.current,
    resolveConflict,
    edit,
    save,
    saveTexts,
    replaceDraft,
    replaceTexts,
    // The draft is gone, so there is nothing left to save.
    discard: () => {
      mayLeaveRef.current = true;
    },
  };
}
