import {
  Popover as PopoverRoot,
  PopoverClose,
  PopoverFooter,
  PopoverPopup,
  PopoverTitle,
  PopoverTrigger,
} from "./Popover";

export type {
  PopoverCloseProps,
  PopoverPopupProps,
  PopoverProps,
  PopoverTitleProps,
  PopoverTriggerProps,
} from "./Popover";

export const Popover = Object.assign(PopoverRoot, {
  Trigger: PopoverTrigger,
  Popup: PopoverPopup,
  Title: PopoverTitle,
  Close: PopoverClose,
  Footer: PopoverFooter,
});
