import { Collapsible } from "@/components/Collapsible/Collapsible";
import styles from "./TicketDraft.module.css";

// The unchanged text a ticket started with, only visible to its author.
export function RawText({ children }: { children: string }) {
  return (
    <Collapsible summary="Raw text">
      <p className={styles["raw-text"]} lang="de">
        {children}
      </p>
    </Collapsible>
  );
}
