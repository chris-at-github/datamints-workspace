import { Button as ButtonRoot } from "./Button";
import { ButtonLink } from "./ButtonLink";
import { IconButton } from "./IconButton";
import { IconLink } from "./IconLink";
import { List } from "./List";
import { Split } from "./Split";

export type { ButtonProps } from "./Button";
export type { ButtonSize, ButtonStyleProps, ButtonVariant } from "./button-class-name";
export type { ButtonLinkProps } from "./ButtonLink";
export type { IconButtonProps } from "./IconButton";
export type { IconLinkProps } from "./IconLink";
export type { ListProps } from "./List";
export type { SplitProps } from "./Split";

export const Button = Object.assign(ButtonRoot, { List, Split, Icon: IconButton, IconLink, Link: ButtonLink });
