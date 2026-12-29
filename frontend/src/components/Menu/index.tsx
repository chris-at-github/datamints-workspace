import {
  Menu as MenuRoot,
  MenuItem,
  MenuItemMeta,
  MenuLinkItem,
  MenuPopup,
  MenuSeparator,
  MenuTrigger,
} from "./Menu";

export type {
  MenuItemProps,
  MenuLinkItemProps,
  MenuPopupProps,
  MenuProps,
  MenuSeparatorProps,
  MenuTriggerProps,
} from "./Menu";

export const Menu = Object.assign(MenuRoot, {
  Trigger: MenuTrigger,
  Popup: MenuPopup,
  Item: MenuItem,
  ItemMeta: MenuItemMeta,
  LinkItem: MenuLinkItem,
  Separator: MenuSeparator,
});
