import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";

export type DiscardDialogProps = {
  open: boolean;
  description?: string;
  onCancel: () => void;
  onDiscard: () => void;
};

// Asks before unsaved changes are lost.
export function DiscardDialog({ open, description = "They are not saved in Odoo.", onCancel, onDiscard }: DiscardDialogProps) {
  return (
    <AlertDialog open={open} onOpenChange={(isOpen) => !isOpen && onCancel()}>
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Discard your changes?</AlertDialog.Title>
          <AlertDialog.Description>{description}</AlertDialog.Description>
          <AlertDialog.Close />
        </AlertDialog.Header>
        <AlertDialog.Footer>
          <AlertDialog.Close>Cancel</AlertDialog.Close>
          <Button variant="danger" onClick={onDiscard}>
            Discard
          </Button>
        </AlertDialog.Footer>
      </AlertDialog.Popup>
    </AlertDialog>
  );
}
