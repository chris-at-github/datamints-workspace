import {
  Dialog as DialogRoot,
  DialogClose,
  DialogPopup,
  DialogSubtitle,
  DialogTitle,
  DialogTrigger,
} from "./Dialog";
import {
  DialogAside,
  DialogBody,
  DialogError,
  DialogFooter,
  DialogFooterStart,
  DialogForm,
  DialogMain,
  DialogToolbar,
  DialogWide,
} from "./DialogLayout";
import { DialogHeader } from "./DialogHeader";

export type {
  DialogCloseProps,
  DialogPopupProps,
  DialogProps,
  DialogSubtitleProps,
  DialogTitleProps,
  DialogTriggerProps,
} from "./Dialog";
export type { DialogBodyProps, DialogFooterProps } from "./DialogLayout";

export const Dialog = Object.assign(DialogRoot, {
  Trigger: DialogTrigger,
  Popup: DialogPopup,
  Form: DialogForm,
  Header: DialogHeader,
  Title: DialogTitle,
  Subtitle: DialogSubtitle,
  Close: DialogClose,
  Body: DialogBody,
  Main: DialogMain,
  Aside: DialogAside,
  Wide: DialogWide,
  Toolbar: DialogToolbar,
  Error: DialogError,
  Footer: DialogFooter,
  FooterStart: DialogFooterStart,
});
