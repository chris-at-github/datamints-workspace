import { DialogHeader } from "@/components/Dialog/DialogHeader";
import { DialogFooter, type DialogFooterProps } from "@/components/Dialog/DialogLayout";
import {
  AlertDialog as AlertDialogRoot,
  AlertDialogClose,
  AlertDialogDescription,
  AlertDialogPopup,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "./AlertDialog";

export type {
  AlertDialogCloseProps,
  AlertDialogDescriptionProps,
  AlertDialogPopupProps,
  AlertDialogProps,
  AlertDialogTitleProps,
  AlertDialogTriggerProps,
} from "./AlertDialog";

// Without a body the footer keeps the white of the dialog.
function AlertDialogFooter({ theme = "default", ...props }: DialogFooterProps) {
  return <DialogFooter theme={theme} {...props} />;
}

export const AlertDialog = Object.assign(AlertDialogRoot, {
  Trigger: AlertDialogTrigger,
  Popup: AlertDialogPopup,
  Header: DialogHeader,
  Title: AlertDialogTitle,
  Description: AlertDialogDescription,
  Close: AlertDialogClose,
  Footer: AlertDialogFooter,
});
