import { useRef, useState } from "react";
import { ApiError } from "@/lib/api";
import { removeFile } from "@/lib/ticket-files";
import {
  changeNote,
  createNote,
  type NoteSuggestion,
  postNote,
  suggestNote,
  type UnpostedNote,
  uploadNoteFile,
} from "@/lib/ticket-notes";
import { getChosenStage, type StageChoiceValue, type StageProblem } from "@/lib/ticket-stages";
import type { TicketKey } from "@/lib/tickets";
import type { FileFailure } from "@/modules/TicketFiles/use-file-upload";
import { useAiInput } from "@/modules/TicketInput/use-ai-input";

export type NoteFile = {
  key: string;
  name: string;
  size: number;
  // The id in the workspace, or the file while it is only in the browser.
  source: number | File;
};

// Odoo may have the note after these errors.
const UNCLEAR_CODES = ["note_unclear", "note_may_be_posting"];
// After these it certainly has not.
const REFUSED_CODES = ["note_rejected", "files_rejected"];

type NoteDraftOptions = {
  ticket: TicketKey;
  // Continues a note that was not posted, null for a new one.
  note: UnpostedNote | null;
  // The note is in Odoo.
  onPosted: (feedback: string, stageProblem: StageProblem | null) => void;
};

// A note until it is in Odoo. It only exists in the browser until "Post", which stores it first, so
// nothing gets lost if Odoo does not take it.
export function useNoteDraft({ ticket, note, onPosted }: NoteDraftOptions) {
  // State would be outdated within a running attempt.
  const storedRef = useRef({ id: note?.id ?? null, text: note?.text ?? "" });
  const nextKeyRef = useRef(0);
  // A stored note was improved before.
  const input = useAiInput<NoteSuggestion>({ text: note?.text, usesAi: note === null });
  // The input that led to the stored note.
  const [storedInput, setStoredInput] = useState({ text: note?.text ?? "", instruction: "" });
  const [files, setFiles] = useState<NoteFile[]>(
    () => note?.files.map(({ id, name, size }) => ({ key: `stored-${id}`, name, size, source: id })) ?? [],
  );
  const [failures, setFailures] = useState<FileFailure[]>([]);
  const [isBusy, setIsBusy] = useState(false);
  // The finished note with the stage, waits for the second "Post".
  const [confirmation, setConfirmation] = useState<(StageChoiceValue & { text: string }) | null>(null);
  // Only trying again is possible, which asks Odoo first.
  const [isUnclear, setIsUnclear] = useState(note !== null && note.state !== "waiting");
  const [error, setError] = useState<unknown>(null);

  async function store(current: string): Promise<number> {
    const stored = storedRef.current;

    if (stored.id === null) {
      stored.id = (await createNote(ticket, current)).id;
    } else if (stored.text !== current) {
      await changeNote(stored.id, current);
    }

    stored.text = current;
    setStoredInput({ text: input.text, instruction: input.instruction });

    return stored.id;
  }

  // Returns whether the workspace has all files. A refused one stays, so it is not left out unnoticed.
  async function uploadFiles(id: number): Promise<boolean> {
    const failed: FileFailure[] = [];

    for (const file of files) {
      if (!(file.source instanceof File)) {
        continue;
      }

      try {
        const { id: fileId } = await uploadNoteFile(id, file.source);
        setFiles((current) => current.map((other) => (other.key === file.key ? { ...other, source: fileId } : other)));
      } catch (reason) {
        failed.push({ name: file.name, reason });
      }
    }

    setFailures(failed);

    return failed.length === 0;
  }

  const ask = () =>
    suggestNote(ticket, { text: input.text, instruction: input.instruction, files: files.map(({ name }) => name) });

  async function post() {
    setIsBusy(true);
    setError(null);
    setFailures([]);

    try {
      const isRetry = isUnclear && storedRef.current.id !== null;
      const answer = isRetry || !input.usesAi ? null : await input.ask(ask);

      if (!isRetry && input.usesAi && !answer) {
        setIsBusy(false);

        return;
      }

      // The stage only changes after the user has seen it.
      if (answer?.stage && !confirmation) {
        setConfirmation({ selection: answer.stage, chosen: answer.stage.proposed, text: answer.text });
        setIsBusy(false);

        return;
      }

      const id = isRetry ? (storedRef.current.id as number) : await store((answer?.text ?? input.text).trim());

      if (isRetry || (await uploadFiles(id))) {
        const stageProblem = await postNote(id, confirmation && getChosenStage(confirmation));
        onPosted(input.usesAi ? (answer?.feedback ?? input.feedback) : "", stageProblem);

        return;
      }
    } catch (reason) {
      const code = reason instanceof ApiError ? (reason.code ?? "") : "";
      setIsUnclear((current) => UNCLEAR_CODES.includes(code) || (current && !REFUSED_CODES.includes(code)));
      setError(reason);
    }

    setIsBusy(false);
  }

  async function remove(file: NoteFile) {
    setError(null);
    setFailures([]);

    try {
      if (typeof file.source === "number") {
        await removeFile(file.source);
      }

      setFiles((current) => current.filter(({ key }) => key !== file.key));
    } catch (reason) {
      setError(reason);
    }
  }

  return {
    input,
    files,
    failures,
    isBusy,
    isUnclear,
    error,
    confirmation,
    chooseStage: (chosen: number | null) => setConfirmation((current) => current && { ...current, chosen }),
    // Back to the own text.
    back() {
      input.back();
      setConfirmation(null);
    },
    // Something that closing would lose.
    hasChanges: input.text !== storedInput.text || input.instruction !== storedInput.instruction || files.some(({ source }) => source instanceof File),
    addFiles(added: File[]) {
      setFailures([]);
      setFiles([...files, ...added.map((file) => ({ key: `new-${nextKeyRef.current++}`, name: file.name, size: file.size, source: file }))]);
    },
    remove,
    post,
  };
}
