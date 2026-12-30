import { useEffect, useEffectEvent, useRef, useState } from "react";
import { useBlocker } from "react-router";
import { changeDraft, type DraftChange, type DraftTexts, type TicketDraft } from "@/lib/ticket-drafts";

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
    setError(null);
    savesRef.current += 1;

    try {
      const saved = await changeDraft(draftRef.current.id, change);
      const sent: Record<string, unknown> = change;

      replaceDraft(saved);
      // A text that was changed again since stays an edit.
      replaceEdits(Object.fromEntries(Object.entries(editsRef.current).filter(([field, value]) => sent[field] !== value)));
    } catch (reason) {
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
