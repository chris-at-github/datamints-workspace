import { useId } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Diff, type DiffProps } from "@/components/Diff/Diff";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { describeLosses, type FormattingLoss, TEXT_LABELS, type TextField } from "@/lib/ticket-texts";
import styles from "./TicketEdit.module.css";

export type TextChangeProps = Pick<DiffProps, "headings"> & {
  field: TextField;
  // null if the text is too long to be shown.
  before: string | null;
  after: string | null;
  losses?: FormattingLoss[];
};

// What a change does to one text of a ticket.
export function TextChange({ field, before, after, losses = [], headings }: TextChangeProps) {
  const headingId = useId();

  return (
    <section className={styles.change} aria-labelledby={headingId}>
      <h3 id={headingId}>{TEXT_LABELS[field]}</h3>
      {losses.length > 0 && <Alert variant="warning">Lost formatting: {describeLosses(losses)}.</Alert>}
      <Comparison before={before} after={after} headings={headings} />
    </section>
  );
}

function Comparison({ before, after, headings }: Pick<TextChangeProps, "before" | "after" | "headings">) {
  if (before === null || after === null) {
    return <EmptyState>The text is too long to be compared here.</EmptyState>;
  }

  return before.trim() === after.trim() ? (
    <EmptyState>Only the formatting changes.</EmptyState>
  ) : (
    <Diff before={before.trim()} after={after.trim()} headings={headings} lang="de" />
  );
}
