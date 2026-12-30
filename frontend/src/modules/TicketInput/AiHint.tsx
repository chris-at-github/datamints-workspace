import { SparklesIcon, XIcon } from "lucide-react";
import { Button } from "@/components/Button";
import { Notice } from "@/components/Notice/Notice";
import styles from "./TicketInput.module.css";

export type AiHintProps = {
  // Empty if the AI had nothing to say.
  text: string;
  onClose: () => void;
};

// What the AI wants to tell the author after a text was written. Stays until it is closed.
export function AiHint({ text, onClose }: AiHintProps) {
  return text ? (
    <section className={styles.hint} aria-label="Hint of the AI">
      <Notice role="status" icon={SparklesIcon} text={<span className={styles.message}>{text}</span>}>
        <Button.Icon
          size="small"
          variant="ghost"
          icon={XIcon}
          aria-label="Close the hint of the AI"
          data-tooltip="Close"
          data-tooltip-align="end"
          onClick={onClose}
        />
      </Notice>
    </section>
  ) : null;
}
