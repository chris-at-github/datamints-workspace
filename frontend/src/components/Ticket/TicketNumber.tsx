import { ExternalLinkIcon } from "lucide-react";
import { Icon } from "@/components/Icon/Icon";
import styles from "./Ticket.module.css";

export type TicketNumberProps = {
  number: string | number;
  // Odoo URL; without it the number is plain text.
  href?: string;
  // Accessible name of the link, e.g. "Open HD 5218 in Odoo (new tab)".
  label?: string;
};

// Number of a ticket; as a link it opens Odoo in a new tab.
export function TicketNumber({ number, href, label }: TicketNumberProps) {
  if (!href) {
    return <span className={styles.ticket__number}>{number}</span>;
  }

  return (
    <a className={styles.ticket__number} href={href} target="_blank" rel="noopener noreferrer" aria-label={label}>
      {number}
      <Icon icon={ExternalLinkIcon} />
    </a>
  );
}
