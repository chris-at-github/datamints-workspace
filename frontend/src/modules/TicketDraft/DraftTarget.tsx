import { useState } from "react";
import { Link } from "react-router";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { Field } from "@/components/Field";
import { Ticket } from "@/components/Ticket/Ticket";
import type { TicketDraft } from "@/lib/ticket-drafts";
import { getTicketPath, type TicketKey } from "@/lib/tickets";
import { GroupFinder } from "@/modules/TicketFinder/GroupFinder";

export type DraftTargetProps = {
  draft: TicketDraft;
  isDisabled: boolean;
  onChoose: (target: TicketKey) => void;
};

// Where the ticket will be created: a team, a project, or below the fixed parent task.
export function DraftTarget({ draft: { parent, target }, isDisabled, onChoose }: DraftTargetProps) {
  const [isOpen, setIsOpen] = useState(false);

  if (parent) {
    return (
      <Field.Set legend="Parent task">
        <Link to={getTicketPath(parent)} lang="de">
          {parent.number} {parent.title}
        </Link>
      </Field.Set>
    );
  }

  return (
    <Field.Set legend="Team or project">
      {target && <Ticket type={target.type} title={target.name} titleLang="de" project={target.customer} />}
      <div>
        <Dialog open={isOpen} onOpenChange={setIsOpen}>
          <Dialog.Trigger render={<Button size="small" />} disabled={isDisabled}>
            {target ? "Change …" : "Choose …"}
          </Dialog.Trigger>
          <GroupFinder
            title="Team or project"
            initialType={target?.type}
            onPick={({ type, id }) => {
              setIsOpen(false);
              onChoose({ type, id });
            }}
          />
        </Dialog>
      </div>
    </Field.Set>
  );
}
