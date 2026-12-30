import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";

export type DiscardDialogProps = {
  open: boolean;
  onCancel: () => void;
  onDiscard: () => void;
};

// Asks before unsaved changes are lost.
export function DiscardDialog({ open, onCancel, onDiscard }: DiscardDialogProps) {
  return (
    <AlertDialog open={open} onOpenChange={(isOpen) => !isOpen && onCancel()}>
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Discard your changes?</AlertDialog.Title>
          <AlertDialog.Description>They are not saved in Odoo.</AlertDialog.Description>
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
