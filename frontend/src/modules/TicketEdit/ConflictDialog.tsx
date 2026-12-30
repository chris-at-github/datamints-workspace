import { RefreshCwIcon, SaveIcon } from "lucide-react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { TextChange } from "./TextChange";
import type { useTextChanges } from "./use-text-changes";

const HEADINGS = { before: "In Odoo", after: "Your text" };

// Somebody else has changed the same text since it was loaded.
export function ConflictDialog({ changes }: { changes: ReturnType<typeof useTextChanges> }) {
  const { edits, conflict, isSaving, error, close, overwrite, reload } = changes;

  return (
    <Dialog open={conflict !== null} onOpenChange={(isOpen) => !isOpen && !isSaving && close()}>
      <Dialog.Popup>
        <Dialog.Header>
          <Dialog.Title>Changed in Odoo</Dialog.Title>
          <Dialog.Subtitle>Nothing was saved yet.</Dialog.Subtitle>
          <Dialog.Close />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {conflict?.isRepeated && (
            <Alert variant="warning" role="alert">
              The ticket was changed again meanwhile.
            </Alert>
          )}
          {conflict?.fields.map((field) => (
            <TextChange
              key={field}
              field={field}
              before={conflict.latest[field].text}
              after={edits[field]}
              losses={conflict.latest[field].losses}
              headings={HEADINGS}
            />
          ))}
        </Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <Dialog.Footer>
          <Dialog.Close disabled={isSaving}>Cancel</Dialog.Close>
          <Button icon={RefreshCwIcon} disabled={isSaving} onClick={reload}>
            Reload
          </Button>
          <Button variant="danger" icon={SaveIcon} isLoading={isSaving} onClick={() => void overwrite()}>
            Overwrite
          </Button>
        </Dialog.Footer>
      </Dialog.Popup>
    </Dialog>
  );
}
