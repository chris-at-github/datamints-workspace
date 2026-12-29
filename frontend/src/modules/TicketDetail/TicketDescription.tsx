import { useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Collapsible } from "@/components/Collapsible/Collapsible";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Loading } from "@/components/Loading/Loading";
import { RichText } from "@/components/RichText/RichText";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { loadDescription, type TicketKey } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import styles from "./TicketDetail.module.css";

export type TicketDescriptionProps = {
  ticket: TicketKey;
  field: "public" | "internal";
  heading: string;
};

// Read from Odoo when it is opened.
export function TicketDescription({ ticket, field, heading }: TicketDescriptionProps) {
  const [openings, setOpenings] = useState(0);
  const { data, error } = useLoad(openings > 0 ? String(openings) : null, () => loadDescription(ticket, field));

  return (
    <Collapsible
      summary={heading}
      onToggle={({ currentTarget }) => {
        if (currentTarget.open) {
          setOpenings((count) => count + 1);
        }
      }}
    >
      {Boolean(error) && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
      {!error && !data && <Loading>Loading …</Loading>}
      {data && (data.html ? <RichText html={data.html} className={styles.description} /> : <EmptyState>No text.</EmptyState>)}
    </Collapsible>
  );
}
