import { useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { EmailPreview } from "@/components/EmailPreview/EmailPreview";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { type MessagePreview as Preview, previewMessage } from "@/lib/customer-messages";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { useLoad } from "@/lib/use-load";

const DELAY_MS = 300;

// The text as the customer gets it, while it is typed.
export function useMessagePreview(text: string) {
  const { data, error } = useLoad(`preview-${text}`, () => previewMessage(text), DELAY_MS);
  // Stays until the next one is there, so the preview does not flicker.
  const [latest, setLatest] = useState<Preview | undefined>(data);

  if (data && data !== latest) {
    setLatest(data);
  }

  return { preview: data ?? latest, error };
}

export type MessagePreviewProps = ReturnType<typeof useMessagePreview>;

export function MessagePreview({ preview, error }: MessagePreviewProps) {
  return (
    <Field>
      <Field.Label nativeLabel={false} render={<span />}>
        Preview
      </Field.Label>
      <PreviewContent preview={preview} error={error} />
    </Field>
  );
}

function PreviewContent({ preview, error }: MessagePreviewProps) {
  if (error) {
    return <Alert variant="error">{ticketErrorMessage(error)}</Alert>;
  }

  if (!preview) {
    return <Loading>Loading …</Loading>;
  }

  return preview.forbidden.length > 0 ? (
    <>
      <Alert variant="error">A message cannot have: {preview.forbidden.join(", ")}.</Alert>
      <Field.Hint>Allowed: paragraphs, line breaks, lists, bold, italic and links.</Field.Hint>
    </>
  ) : (
    <EmailPreview aria-label="Preview of the message" html={preview.html} />
  );
}
