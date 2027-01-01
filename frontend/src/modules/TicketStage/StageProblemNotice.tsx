import { CircleAlertIcon, ExternalLinkIcon, XIcon } from "lucide-react";
import { Button } from "@/components/Button";
import { Notice } from "@/components/Notice/Notice";
import type { StageProblem } from "@/lib/ticket-stages";
import styles from "./TicketStage.module.css";

const PROBLEMS: Record<StageProblem, string> = {
  changed_meanwhile: "The stage was changed in Odoo meanwhile, so it was kept.",
  unavailable: "The ticket can no longer go to the chosen stage, so it was kept.",
  failed: "The stage could not be changed.",
};

export type StageProblemNoticeProps = {
  problem: StageProblem;
  odooUrl: string;
  onClose: () => void;
};

// The text is in Odoo, only the stage is not as chosen. Stays until it is closed.
export function StageProblemNotice({ problem, odooUrl, onClose }: StageProblemNoticeProps) {
  return (
    <section className={styles.problem} aria-label="Stage not changed">
      <Notice role="status" icon={CircleAlertIcon} text={PROBLEMS[problem]}>
        <Button.Link size="small" icon={ExternalLinkIcon} to={odooUrl} target="_blank" rel="noopener noreferrer">
          Open in Odoo
        </Button.Link>
        <Button.Icon
          size="small"
          variant="ghost"
          icon={XIcon}
          aria-label="Close the hint about the stage"
          data-tooltip="Close"
          data-tooltip-align="end"
          onClick={onClose}
        />
      </Notice>
    </section>
  );
}
