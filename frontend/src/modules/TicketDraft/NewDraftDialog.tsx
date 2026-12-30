import { PlusIcon } from "lucide-react";
import { type FormEvent, type RefObject, useRef, useState } from "react";
import { useNavigate } from "react-router";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Dialog } from "@/components/Dialog";
import { Field } from "@/components/Field";
import { createDraft, getDraftPath, MAX_TEXT_LENGTH, MAX_TITLE_LENGTH } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { PREPARE_ON_OPEN } from "./use-preparation";

// "New ticket": starts a draft with a title, a raw text or both and opens it.
export function NewDraftDialog() {
  const titleRef = useRef<HTMLInputElement>(null);

  return (
    <Dialog>
      <Dialog.Trigger render={<Button icon={PlusIcon} />}>New ticket …</Dialog.Trigger>
      <Dialog.Popup initialFocus={titleRef}>
        <NewDraftForm titleRef={titleRef} />
      </Dialog.Popup>
    </Dialog>
  );
}

function NewDraftForm({ titleRef }: { titleRef: RefObject<HTMLInputElement | null> }) {
  const navigate = useNavigate();
  const [isSaving, setIsSaving] = useState(false);
  const [isEmpty, setIsEmpty] = useState(false);
  const [error, setError] = useState<unknown>(null);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const title = String(data.get("title")).trim();
    const rawText = String(data.get("rawText")).trim();

    setError(null);
    setIsEmpty(!title && !rawText);

    if (!title && !rawText) {
      return;
    }

    setIsSaving(true);

    try {
      const draft = await createDraft({ title, rawText });

      await navigate(getDraftPath(draft.id), {
        state: rawText && data.has("prepare") ? PREPARE_ON_OPEN : undefined,
      });
    } catch (reason) {
      setError(reason);
      setIsSaving(false);
    }
  }

  return (
    <Dialog.Form noValidate onSubmit={(event) => void handleSubmit(event)}>
      <Dialog.Header>
        <Dialog.Title>New ticket</Dialog.Title>
        <Dialog.Close />
      </Dialog.Header>
      <Dialog.Body isSingle>
        <Field>
          <Field.Label>Title</Field.Label>
          <Field.Control ref={titleRef} name="title" lang="de" autoComplete="off" maxLength={MAX_TITLE_LENGTH} />
        </Field>
        <Field>
          <Field.Label>Raw text</Field.Label>
          <Field.Hint>Notes or an email. Cannot be changed later.</Field.Hint>
          <Field.Textarea name="rawText" lang="de" maxLength={MAX_TEXT_LENGTH} />
        </Field>
        <CheckboxField name="prepare" defaultChecked>
          Prepare the raw text with AI
        </CheckboxField>
      </Dialog.Body>
      {(isEmpty || error !== null) && (
        <Dialog.Error>
          <Alert variant="error">{isEmpty ? "Enter a title or a raw text." : ticketErrorMessage(error)}</Alert>
        </Dialog.Error>
      )}
      <Dialog.Footer>
        <Button type="submit" variant="primary" icon={PlusIcon} isLoading={isSaving}>
          Create draft
        </Button>
      </Dialog.Footer>
    </Dialog.Form>
  );
}
