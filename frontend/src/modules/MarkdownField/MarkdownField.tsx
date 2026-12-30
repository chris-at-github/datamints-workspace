import { useId, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { RichText } from "@/components/RichText/RichText";
import { Segmented } from "@/components/Segmented/Segmented";
import { MAX_TEXT_LENGTH, previewMarkdown } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { useLoad } from "@/lib/use-load";
import styles from "./MarkdownField.module.css";

type View = "edit" | "preview";

const VIEWS: { value: View; label: string }[] = [
  { value: "edit", label: "Edit" },
  { value: "preview", label: "Preview" },
];

export type MarkdownFieldProps = {
  label: string;
  hint?: string;
  value: string;
  isReadOnly: boolean;
  isCompact?: boolean;
  onChange: (value: string) => void;
  // The field was left.
  onLeave?: () => void;
};

// A Markdown text with a preview of how it will look in Odoo.
export function MarkdownField({ label, hint, value, isReadOnly, isCompact, onChange, onLeave }: MarkdownFieldProps) {
  const [view, setView] = useState<View>("edit");
  const labelId = useId();

  return (
    <Field>
      <Field.Header>
        <Field.Label id={labelId}>{label}</Field.Label>
        <Field.Tools>
          <Segmented size="small" aria-label={`View of ${label}`} options={VIEWS} value={view} onValueChange={setView} />
        </Field.Tools>
      </Field.Header>
      {hint && <Field.Hint>{hint}</Field.Hint>}
      {view === "preview" ? (
        <div className={styles.preview} role="group" aria-labelledby={labelId}>
          <Preview markdown={value} />
        </div>
      ) : (
        <Field.Textarea
          lang="de"
          isCompact={isCompact}
          rows={isCompact ? 4 : undefined}
          maxLength={MAX_TEXT_LENGTH}
          readOnly={isReadOnly}
          value={value}
          onValueChange={onChange}
          onBlur={onLeave}
        />
      )}
    </Field>
  );
}

function Preview({ markdown }: { markdown: string }) {
  const { data, error } = useLoad(markdown, () => previewMarkdown(markdown));

  if (error) {
    return <Alert variant="error">{ticketErrorMessage(error)}</Alert>;
  }

  if (!data) {
    return <Loading>Loading …</Loading>;
  }

  return data.html ? <RichText html={data.html} /> : <EmptyState>No text.</EmptyState>;
}
