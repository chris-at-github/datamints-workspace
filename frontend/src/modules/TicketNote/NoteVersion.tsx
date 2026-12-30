import { Field } from "@/components/Field";

// The note the AI wrote, while the author decides about it.
export function NoteVersion({ text }: { text: string }) {
  return (
    <Field>
      <Field.Label>Version of the AI</Field.Label>
      <Field.Textarea lang="de" isCompact rows={4} readOnly value={text} />
    </Field>
  );
}
