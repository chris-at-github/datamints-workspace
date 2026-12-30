import { useState } from "react";
import { ApiError } from "@/lib/api";
import { changeNoteText, loadNoteText, type NoteSuggestion, suggestNote } from "@/lib/ticket-notes";
import type { TicketText } from "@/lib/ticket-texts";
import type { TicketKey, TicketMessage } from "@/lib/tickets";
import { useAiInput } from "@/modules/TicketInput/use-ai-input";

type NoteChangeOptions = {
  ticket: TicketKey;
  message: TicketMessage;
  // The version the change starts from, undefined while it loads.
  loaded: TicketText | undefined;
  // Odoo has the new text.
  onSaved: (feedback: string) => void;
};

// A text on its way to Odoo that needs a decision first.
type Pending = { text: string; feedback: string; version: TicketText };

const isSame = (version: TicketText, text: string) => version.text?.trim() === text.trim();

// The text of an own note in Odoo. The change only exists in the browser until it is saved.
export function useNoteChange({ ticket, message, loaded, onSaved }: NoteChangeOptions) {
  // After a conflict.
  const [newerBase, setNewerBase] = useState<TicketText | null>(null);
  const base = newerBase ?? loaded;
  const input = useAiInput<NoteSuggestion>({ text: base?.text ?? "" });
  // Saving would lose formatting.
  const [loss, setLoss] = useState<Pending | null>(null);
  const [conflict, setConflict] = useState<(Pending & { isRepeated: boolean }) | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const hasChanges = base !== undefined && (!isSame(base, input.text) || input.instruction.trim() !== "");

  async function write({ text, feedback, version }: Pending) {
    try {
      await changeNoteText(ticket, message.id, { text, hash: version.hash, acceptFormattingLoss: version.losses.length > 0 });
      onSaved(feedback);
    } catch (reason) {
      if (!(reason instanceof ApiError) || reason.code !== "note_changed") {
        throw reason;
      }

      const latest = await loadNoteText(ticket, message.id);

      // An earlier change whose answer got lost has arrived.
      if (isSame(latest, text)) {
        onSaved(feedback);

        return;
      }

      setLoss(null);
      setConflict({ text, feedback, version: latest, isRepeated: conflict !== null });
    }
  }

  async function run(action: () => Promise<void>) {
    setIsSaving(true);
    setError(null);

    try {
      await action();
    } catch (reason) {
      setError(reason);
    }

    setIsSaving(false);
  }

  async function submit(version: TicketText) {
    const answer = input.usesAi
      ? await input.ask(() =>
          suggestNote(ticket, {
            text: input.text,
            instruction: input.instruction,
            files: message.attachments,
            message: message.id,
          }),
        )
      : null;

    if (input.usesAi && !answer) {
      return;
    }

    const next = { text: (answer?.text ?? input.text).trim(), feedback: answer?.feedback ?? "", version };

    if (version.losses.length > 0 && !isSame(version, next.text)) {
      setLoss(next);
    } else {
      await write(next);
    }
  }

  function close() {
    setLoss(null);
    setConflict(null);
    setError(null);
  }

  return {
    base,
    input,
    hasChanges,
    canSubmit: base !== undefined && input.text.trim() !== "" && (input.usesAi || hasChanges),
    loss,
    conflict,
    isSaving,
    error,
    submit: () => (base ? run(() => submit(base)) : Promise.resolve()),
    // Writes over the version the dialog shows, a newer one leads to another question.
    confirm: (pending: Pending) => run(() => write(pending)),
    // Keeps the own text.
    close,
    reload() {
      if (conflict) {
        setNewerBase(conflict.version);
        input.revert();
        close();
      }
    },
  };
}
