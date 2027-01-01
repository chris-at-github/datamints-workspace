import type { ComponentProps } from "react";
import { Tag } from "@/components/Tag/Tag";
import { mergeClassName } from "@/lib/class-names";
import styles from "./RecipientList.module.css";

// Needs an aria-label.
export function RecipientList({ className, ...props }: ComponentProps<"ul">) {
  return <ul className={mergeClassName(styles["recipient-list"], className)} {...props} />;
}

export type RecipientListItemProps = {
  name: string;
  // Empty if there is none, then no mail can arrive.
  email: string;
  // Gets no mail, only a notification in Odoo.
  isInbox?: boolean;
};

export function RecipientListItem({ name, email, isInbox = false }: RecipientListItemProps) {
  return (
    <li className={styles["recipient-list__item"]}>
      <span className={styles["recipient-list__name"]}>{name}</span>
      {email && <span className={styles["recipient-list__email"]}>{email}</span>}
      {isInbox && <Tag>Only in Odoo</Tag>}
      {!isInbox && !email && <Tag>No email address</Tag>}
    </li>
  );
}
