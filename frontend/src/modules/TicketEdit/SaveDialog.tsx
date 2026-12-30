import { SaveIcon } from "lucide-react";
import type { ReactNode } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { ticketErrorMessage } from "@/lib/ticket-errors";

export type SaveDialogProps = {
  open: boolean;
  isSaving: boolean;
  error: unknown;
  onClose: () => void;
  onSave: () => void;
  // A TextChange per changed text.
  children: ReactNode;
};

// Compares texts before they are written to Odoo.
export function SaveDialog({ open, isSaving, error, onClose, onSave, children }: SaveDialogProps) {
  return (
    <Dialog open={open} onOpenChange={(isOpen) => !isOpen && !isSaving && onClose()}>
      <Dialog.Popup>
        <Dialog.Header>
          <Dialog.Title>Save changes?</Dialog.Title>
          <Dialog.Close />
        </Dialog.Header>
        <Dialog.Body isSingle>{children}</Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <Dialog.Footer>
          <Button variant="primary" icon={SaveIcon} isLoading={isSaving} onClick={onSave}>
            Save
          </Button>
        </Dialog.Footer>
      </Dialog.Popup>
    </Dialog>
  );
}
