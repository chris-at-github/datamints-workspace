import { RefreshCwIcon, SendIcon, Trash2Icon } from "lucide-react";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Dialog } from "@/components/Dialog";
import { Field } from "@/components/Field";
import { Segmented } from "@/components/Segmented/Segmented";
import styles from "./components.module.css";
import { STAGES } from "./demo-data";

// The triggers open the dialogs; Base UI renders them in a portal.
export function DialogDemo() {
  return (
    <div className={styles.specimen__row}>
      <Dialog>
        <Dialog.Trigger render={<Button />}>Open dialog</Dialog.Trigger>
        <Dialog.Popup>
          <Dialog.Header>
            <Dialog.Title>Send the message to the customer?</Dialog.Title>
            <Dialog.Close />
          </Dialog.Header>
          <Dialog.Body>
            <Dialog.Main>
              <Field>
                <Field.Label>Message</Field.Label>
                <Field.Textarea isCompact rows={4} defaultValue={"Hallo Frau Wenninger,\n\nanbei die aktualisierte Version."} />
              </Field>
            </Dialog.Main>
            <Dialog.Aside>
              <Dialog.Toolbar>
                <Button variant="ghost" size="small" icon={RefreshCwIcon}>
                  Reload
                </Button>
              </Dialog.Toolbar>
              <Field.Set legend="Recipients">
                <CheckboxField defaultChecked>Anna Wenninger</CheckboxField>
                <CheckboxField>Support</CheckboxField>
              </Field.Set>
            </Dialog.Aside>
            <Dialog.Wide>
              <Field.Set legend="Stage after sending">
                <Segmented options={STAGES} defaultValue="waiting" aria-label="Stage after sending" />
              </Field.Set>
            </Dialog.Wide>
          </Dialog.Body>
          <Dialog.Footer>
            <Dialog.Close render={<Button variant="primary" icon={SendIcon} />}>Send</Dialog.Close>
          </Dialog.Footer>
        </Dialog.Popup>
      </Dialog>
      <Dialog>
        <Dialog.Trigger render={<Button />}>Open medium dialog</Dialog.Trigger>
        <Dialog.Popup size="medium">
          <Dialog.Header>
            <Dialog.Title>New note</Dialog.Title>
            <Dialog.Close />
          </Dialog.Header>
          <Dialog.Body isSingle>
            <Field>
              <Field.Label>Text</Field.Label>
              <Field.Textarea isCompact rows={4} />
            </Field>
          </Dialog.Body>
          <Dialog.Footer>
            <Dialog.Close render={<Button variant="primary" icon={SendIcon} />}>Post</Dialog.Close>
          </Dialog.Footer>
        </Dialog.Popup>
      </Dialog>
      <AlertDialog>
        <AlertDialog.Trigger>Open small dialog</AlertDialog.Trigger>
        <AlertDialog.Popup>
          <AlertDialog.Header>
            <AlertDialog.Title>Discard the draft?</AlertDialog.Title>
            <AlertDialog.Description>The draft is deleted; nothing is sent.</AlertDialog.Description>
            <AlertDialog.Close />
          </AlertDialog.Header>
          <AlertDialog.Footer>
            <AlertDialog.Close render={<Button variant="danger" icon={Trash2Icon} />}>Discard</AlertDialog.Close>
          </AlertDialog.Footer>
        </AlertDialog.Popup>
      </AlertDialog>
    </div>
  );
}
