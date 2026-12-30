import { useState } from "react";
import { ApiError } from "@/lib/api";
import {
  changeTicketTexts,
  type DescriptionField,
  loadTicketTexts,
  type Suggestion,
  suggestText,
  TEXT_FIELDS,
  type TextField,
  type TicketTexts,
} from "@/lib/ticket-texts";
import type { TicketKey } from "@/lib/tickets";
import { useAiInput } from "@/modules/TicketInput/use-ai-input";

type NewTexts = Partial<Record<TextField, string>>;

// Texts on their way to Odoo, and the version they are based on.
type Pending = { texts: NewTexts; version: TicketTexts; feedback: string };

// How often a text is appended to a newer version before the author is asked to try again.
const MAX_APPEND_ATTEMPTS = 3;

export const getPendingFields = ({ texts }: Pick<Pending, "texts">) => TEXT_FIELDS.filter((field) => texts[field] !== undefined);

// Only the fields that differ from Odoo.
function toPending(texts: NewTexts, version: TicketTexts, feedback: string): Pending {
  const changed = TEXT_FIELDS.filter((field) => texts[field] !== undefined && texts[field] !== version[field].text?.trim());

  return { texts: Object.fromEntries(changed.map((field) => [field, texts[field]])), version, feedback };
}

export const toPendingAnswer = ({ title, text, base, feedback }: Suggestion, field: DescriptionField) =>
  toPending({ title: title.trim(), [field]: text.trim() }, base, feedback);

const isChangedInOdoo = (reason: unknown) => reason instanceof ApiError && reason.code === "ticket_changed";

type DescriptionChangeOptions = {
  ticket: TicketKey;
  // Odoo has the new texts.
  onSaved: (feedback: string) => void;
};

// Brings a text into one of the two descriptions of a ticket.
export function useDescriptionChange({ ticket, onSaved }: DescriptionChangeOptions) {
  const [field, setField] = useState<DescriptionField>("description");
  const input = useAiInput<Suggestion>();
  // Waits for the author, because the customer sees it or formatting gets lost.
  const [comparison, setComparison] = useState<Pending | null>(null);
  const [conflict, setConflict] = useState<(Pending & { isRepeated: boolean }) | null>(null);
  // The AI had nothing to change; its hints say why.
  const [unchanged, setUnchanged] = useState<{ feedback: string } | null>(null);
  const [isBusy, setIsBusy] = useState(false);
  const [error, setError] = useState<unknown>(null);

  const send = ({ texts, version }: Pending) =>
    changeTicketTexts(ticket, {
      ...Object.fromEntries(getPendingFields({ texts }).map((name) => [name, { text: texts[name], hash: version[name].hash }])),
      // Every loss was shown before.
      acceptFormattingLoss: getPendingFields({ texts }).some((name) => version[name].losses.length > 0),
    });

  async function write(pending: Pending) {
    try {
      await send(pending);
      onSaved(pending.feedback);
    } catch (reason) {
      if (!isChangedInOdoo(reason)) {
        throw reason;
      }

      const latest = toPending(pending.texts, await loadTicketTexts(ticket), pending.feedback);

      // An earlier change whose answer got lost has arrived.
      if (getPendingFields(latest).length === 0) {
        onSaved(pending.feedback);

        return;
      }

      setComparison(null);
      setConflict({ ...latest, isRepeated: conflict !== null });
    }
  }

  // Nothing is replaced, so a change made in Odoo meanwhile needs no question.
  async function append() {
    for (let attempt = 1; ; attempt++) {
      const version = await loadTicketTexts(ticket);
      const current = version[field].text;

      if (current === null) {
        throw new ApiError(422, "text_too_long", "The description is too long.");
      }

      const pending = toPending({ [field]: `${current.trim()}\n\n${input.text.trim()}`.trim() }, version, "");

      if (version[field].losses.length > 0) {
        setComparison(pending);

        return;
      }

      try {
        await send(pending);
        onSaved("");

        return;
      } catch (reason) {
        if (!isChangedInOdoo(reason) || attempt === MAX_APPEND_ATTEMPTS) {
          throw reason;
        }
      }
    }
  }

  async function improve(isFresh: boolean) {
    const wasShown = !isFresh && input.contradiction !== null;
    const answer = await input.ask(() => suggestText(ticket, { field, text: input.text, instruction: input.instruction }), isFresh);

    if (!answer) {
      return;
    }

    const pending = toPendingAnswer(answer, field);
    const fields = getPendingFields(pending);

    if (fields.length === 0) {
      setUnchanged({ feedback: answer.feedback });
    } else if (
      !wasShown &&
      // The customer sees title and description.
      (fields.some((name) => name !== "internalDescription") || fields.some((name) => answer.base[name].losses.length > 0))
    ) {
      setComparison(pending);
    } else {
      await write(pending);
    }
  }

  async function run(action: () => Promise<void>) {
    setIsBusy(true);
    setError(null);
    setUnchanged(null);

    try {
      await action();
    } catch (reason) {
      setError(reason);
    }

    setIsBusy(false);
  }

  function close() {
    setComparison(null);
    setConflict(null);
    setError(null);
  }

  const hasText = input.text.trim() !== "";
  const hasInstruction = input.usesAi && input.instruction.trim() !== "";

  return {
    field,
    setField(value: DescriptionField) {
      setField(value);
      input.forgetAnswer();
    },
    input,
    canSubmit: hasText || hasInstruction,
    comparison,
    conflict,
    unchanged,
    isBusy,
    error,
    submit: () => run(() => (input.usesAi ? improve(false) : append())),
    // Writes the version the dialog shows, a newer one in Odoo leads to a question.
    confirm: (pending: Pending) => run(() => write(pending)),
    // Works the text into the newer version.
    startAgain() {
      close();

      return run(() => (input.usesAi ? improve(true) : append()));
    },
    // Keeps the own text.
    close,
  };
}
