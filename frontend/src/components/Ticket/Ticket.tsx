import type { ReactNode } from "react";
import { Link } from "react-router";
import { TicketBadge } from "@/components/TicketBadge/TicketBadge";
import { mergeClassName } from "@/lib/class-names";
import type { TicketType } from "@/lib/tickets";
import styles from "./Ticket.module.css";

// small: in choices, options and child rows; default: in list rows; large: header of a detail page.
// Without a size the cell inherits the font size.
export type TicketSize = "small" | "default" | "large";

export type TicketProps = {
  // Badge in the first column; without it the cell has one column (team, project, ambiguous request).
  type?: TicketType;
  title: ReactNode;
  // Internal link of the title, e.g. the detail page.
  to?: string;
  // Element of the title when it is no link, e.g. "h1" in the large variant.
  titleAs?: "span" | "h1" | "h2" | "h3";
  // Language of the title; Odoo titles are German.
  titleLang?: string;
  // Number and project in the line below the title; the number is usually a TicketNumber.
  number?: ReactNode;
  project?: ReactNode;
  // Line with the last activity, e.g. a Live dot and relative times.
  activity?: ReactNode;
  // Extra information as small items, e.g. tags.
  meta?: ReactNode[];
  size?: TicketSize;
  // Finished entry: the title is not highlighted.
  isMuted?: boolean;
  // Spans instead of divs, so the cell may sit inside a button, e.g. an option of the ticket finder.
  isInline?: boolean;
  className?: string;
};

export function Ticket({
  type,
  title,
  to,
  titleAs: TitleTag = "span",
  titleLang,
  number,
  project,
  activity,
  meta,
  size,
  isMuted,
  isInline,
  className,
}: TicketProps) {
  const Box = isInline ? "span" : "div";
  const hasContext = Boolean(number) || Boolean(project);

  return (
    <Box
      className={mergeClassName(
        styles.ticket,
        size ? styles[`ticket--${size}`] : undefined,
        isMuted ? styles["ticket--muted"] : undefined,
        className,
      )}
    >
      {type && (
        <span className={styles.ticket__type}>
          <TicketBadge type={type} />
        </span>
      )}
      <Box className={styles.ticket__line}>
        {to ? (
          <Link className={styles.ticket__title} to={to} lang={titleLang}>
            {title}
          </Link>
        ) : (
          <TitleTag className={styles.ticket__title} lang={titleLang}>
            {title}
          </TitleTag>
        )}
      </Box>
      {hasContext && (
        <Box className={styles.ticket__context}>
          {number}
          {project && <span className={styles.ticket__project}>{project}</span>}
        </Box>
      )}
      {activity && <Box className={styles.ticket__activity}>{activity}</Box>}
      {meta && meta.length > 0 && (
        <Box className={styles.ticket__meta}>
          {meta.map((item, index) => (
            <span key={index} className={styles["ticket__meta-item"]}>
              {item}
            </span>
          ))}
        </Box>
      )}
    </Box>
  );
}
