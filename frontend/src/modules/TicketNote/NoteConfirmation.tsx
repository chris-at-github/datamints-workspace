import { type ReactNode, useEffect, useRef } from "react";
import { Field } from "@/components/Field";
import styles from "./TicketNote.module.css";

export type NoteConfirmationProps = {
  // As it will be posted.
  text: string;
  // The stage.
  children: ReactNode;
};

// Replaces the fields of the dialog if the stage changes with the note.
export function NoteConfirmation({ text, children }: NoteConfirmationProps) {
  const ref = useRef<HTMLDivElement>(null);

  // The button that had the focus now does something else.
  useEffect(() => ref.current?.focus(), []);

  return (
    <div ref={ref} className={styles.confirmation} role="group" aria-label="Note and stage" tabIndex={-1}>
      <Field>
        <Field.Label>Version of the AI</Field.Label>
        <Field.Textarea lang="de" className={styles.confirmation__text} isCompact rows={4} readOnly value={text} />
      </Field>
      {children}
    </div>
  );
}
