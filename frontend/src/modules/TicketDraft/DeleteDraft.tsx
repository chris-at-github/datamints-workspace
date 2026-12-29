import { Trash2Icon } from "lucide-react";
import type { ReactElement } from "react";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";

export type DeleteDraftProps = {
  // The button that opens the question.
  trigger: ReactElement;
  onDelete: () => void;
};

// A draft exists nowhere else, so deleting it asks first.
export function DeleteDraft({ trigger, onDelete }: DeleteDraftProps) {
  return (
    <AlertDialog>
      <AlertDialog.Trigger render={trigger} />
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Delete the draft?</AlertDialog.Title>
          <AlertDialog.Description>It cannot be restored.</AlertDialog.Description>
          <AlertDialog.Close />
        </AlertDialog.Header>
        <AlertDialog.Footer>
          <AlertDialog.Close>Cancel</AlertDialog.Close>
          <AlertDialog.Close render={<Button variant="danger" icon={Trash2Icon} />} onClick={onDelete}>
            Delete
          </AlertDialog.Close>
        </AlertDialog.Footer>
      </AlertDialog.Popup>
    </AlertDialog>
  );
}
