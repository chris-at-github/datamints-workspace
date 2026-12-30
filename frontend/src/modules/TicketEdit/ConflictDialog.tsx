import { RefreshCwIcon, SaveIcon } from "lucide-react";
import type { ReactNode } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { ticketErrorMessage } from "@/lib/ticket-errors";

// For the comparisons in the dialog.
export const CONFLICT_HEADINGS = { before: "In Odoo", after: "Your text" };

export type ConflictDialogProps = {
  open: boolean;
  // Changed once more while the dialog was open.
  isRepeated: boolean;
  isSaving: boolean;
  error: unknown;
  // Keeps the own text.
  onClose: () => void;
  // What happens with the newer version depends on the dialog below.
  reloadLabel?: string;
  onReload: () => void;
  onOverwrite: () => void;
  // A TextChange per text in conflict.
  children: ReactNode;
};

// Somebody else has changed the same text since it was loaded.
export function ConflictDialog({ open, isRepeated, isSaving, error, onClose, reloadLabel = "Reload", onReload, onOverwrite, children }: ConflictDialogProps) {
  return (
    <Dialog open={open} onOpenChange={(isOpen) => !isOpen && !isSaving && onClose()}>
      <Dialog.Popup>
        <Dialog.Header>
          <Dialog.Title>Changed in Odoo</Dialog.Title>
          <Dialog.Subtitle>Nothing was saved yet.</Dialog.Subtitle>
          <Dialog.Close />
        </Dialog.Header>
        <Dialog.Body isSingle>
          {isRepeated && (
            <Alert variant="warning" role="alert">
              It was changed again meanwhile.
            </Alert>
          )}
          {children}
        </Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <Dialog.Footer>
          <Dialog.Close disabled={isSaving}>Cancel</Dialog.Close>
          <Button icon={RefreshCwIcon} disabled={isSaving} onClick={onReload}>
            {reloadLabel}
          </Button>
          <Button variant="danger" icon={SaveIcon} isLoading={isSaving} onClick={onOverwrite}>
            Overwrite
          </Button>
        </Dialog.Footer>
      </Dialog.Popup>
    </Dialog>
  );
}
