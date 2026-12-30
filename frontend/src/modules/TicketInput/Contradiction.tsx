import { type ReactNode, useEffect, useRef } from "react";
import { Alert } from "@/components/Alert/Alert";
import styles from "./TicketInput.module.css";

export type ContradictionProps = {
  text: string;
  // The version of the AI.
  children: ReactNode;
};

// Replaces the fields of a dialog when the AI found something that speaks against writing.
export function Contradiction({ text, children }: ContradictionProps) {
  const ref = useRef<HTMLDivElement>(null);

  // The button that had the focus now does something else.
  useEffect(() => ref.current?.focus(), []);

  return (
    <div ref={ref} className={styles.fields} role="group" aria-label="Contradiction" tabIndex={-1}>
      <Alert variant="warning" role="alert" className={styles.message}>
        {text}
      </Alert>
      {children}
    </div>
  );
}
