import { useEffect, useRef, useState } from "react";
import { useBlocker } from "react-router";
import { ApiError } from "@/lib/api";
import type { DraftTexts } from "@/lib/ticket-drafts";
import { changeTicketTexts, loadTicketTexts, type TextField, type TicketTexts } from "@/lib/ticket-texts";
import type { TicketKey } from "@/lib/tickets";
import { getChangedFields, getConflicts, rebaseEdits, toChange, toEdits } from "./text-edits";

export type Conflict = {
  latest: TicketTexts;
  fields: TextField[];
  // Changed once more while the dialog was open.
  isRepeated: boolean;
};

type TextChangesOptions = {
  ticket: TicketKey;
  texts: TicketTexts;
  // Odoo has the texts of the editor.
  onSaved: () => void;
};

// The texts of a ticket in the editor. They only exist in the browser until they are saved.
export function useTextChanges({ ticket, texts, onSaved }: TextChangesOptions) {
  // The version the edits are based on.
  const [base, setBase] = useState(texts);
  const [edits, setEdits] = useState(() => toEdits(texts));
  const [isConfirming, setIsConfirming] = useState(false);
  const [conflict, setConflict] = useState<Conflict | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const mayLeaveRef = useRef(false);
  const changedFields = getChangedFields(base, edits);
  const hasChanges = changedFields.length > 0;

  const blocker = useBlocker(({ currentLocation, nextLocation }) =>
    hasChanges && !mayLeaveRef.current && currentLocation.pathname !== nextLocation.pathname,
  );

  // Closing or reloading the tab; the browser asks with its own text.
  useEffect(() => {
    if (!hasChanges) {
      return;
    }

    const ask = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener("beforeunload", ask);

    return () => window.removeEventListener("beforeunload", ask);
  }, [hasChanges]);

  function finish() {
    mayLeaveRef.current = true;
    onSaved();
  }

  // Somebody else changed the ticket: asks about fields both have changed, the others follow Odoo.
  async function handleChangedTicket(sentBase: TicketTexts, sentEdits: DraftTexts) {
    const latest = await loadTicketTexts(ticket);
    const fields = getConflicts(sentBase, latest, sentEdits);

    if (fields.length > 0) {
      setIsConfirming(false);
      setConflict({ latest, fields, isRepeated: conflict !== null });

      return;
    }

    const rebased = rebaseEdits(sentBase, latest, sentEdits);
    setBase(latest);
    setEdits(rebased);
    setConflict(null);

    // An earlier change whose answer got lost has arrived.
    if (getChangedFields(latest, rebased).length === 0) {
      finish();
    } else {
      setIsConfirming(true);
    }
  }

  async function save(sentBase: TicketTexts, sentEdits: DraftTexts) {
    setIsSaving(true);
    setError(null);

    try {
      try {
        await changeTicketTexts(ticket, toChange(sentBase, sentEdits));
        finish();
      } catch (reason) {
        if (!(reason instanceof ApiError) || reason.code !== "ticket_changed") {
          throw reason;
        }

        await handleChangedTicket(sentBase, sentEdits);
      }
    } catch (reason) {
      setError(reason);
    }

    setIsSaving(false);
  }

  function close() {
    setIsConfirming(false);
    setConflict(null);
    setError(null);
  }

  return {
    base,
    edits,
    changedFields,
    isConfirming,
    conflict,
    isSaving,
    error,
    blocker,
    edit: (field: keyof DraftTexts, value: string) => setEdits((current) => ({ ...current, [field]: value })),
    replaceEdits: setEdits,
    // Shows what would change.
    confirm: () => setIsConfirming(true),
    // Keeps the own texts.
    close,
    save: () => save(base, edits),
    // Writes over the version the dialog shows, a newer one leads to another question.
    // Fields only changed in Odoo stay as they are there.
    overwrite: () => (conflict ? save(conflict.latest, rebaseEdits(base, conflict.latest, edits)) : Promise.resolve()),
    // Takes the fields of the conflict from Odoo.
    reload() {
      if (conflict) {
        setEdits(rebaseEdits(base, conflict.latest, edits, conflict.fields));
        setBase(conflict.latest);
        close();
      }
    },
  };
}
