import { SaveIcon } from "lucide-react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { TextChange } from "./TextChange";
import type { useTextChanges } from "./use-text-changes";

// Compares the texts before they are written to Odoo.
export function SaveDialog({ changes }: { changes: ReturnType<typeof useTextChanges> }) {
  const { base, edits, changedFields, isConfirming, isSaving, error, close, save } = changes;

  return (
    <Dialog open={isConfirming} onOpenChange={(isOpen) => !isOpen && !isSaving && close()}>
      <Dialog.Popup>
        <Dialog.Header>
          <Dialog.Title>Save changes?</Dialog.Title>
          <Dialog.Close />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {changedFields.map((field) => (
            <TextChange key={field} field={field} before={base[field].text} after={edits[field]} losses={base[field].losses} />
          ))}
        </Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <Dialog.Footer>
          <Button variant="primary" icon={SaveIcon} isLoading={isSaving} onClick={() => void save()}>
            Save
          </Button>
        </Dialog.Footer>
      </Dialog.Popup>
    </Dialog>
  );
}
