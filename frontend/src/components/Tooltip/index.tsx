import { Tooltip as TooltipRoot, TooltipPopup, TooltipTrigger } from "./Tooltip";

export type { TooltipPopupProps, TooltipProps, TooltipTriggerProps } from "./Tooltip";

export const Tooltip = Object.assign(TooltipRoot, { Trigger: TooltipTrigger, Popup: TooltipPopup });
