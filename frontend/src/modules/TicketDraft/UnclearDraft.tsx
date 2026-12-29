import { LockOpenIcon, RefreshCwIcon } from "lucide-react";
import { useEffect, useState } from "react";
import { ActionBar, ActionBarNote } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { ListRow } from "@/components/ListRow/ListRow";
import { Loading } from "@/components/Loading/Loading";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { ticketTypeAbbreviation } from "@/components/TicketBadge/TicketBadge";
import { loadDraftMatches, type TicketDraft } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { useLoad } from "@/lib/use-load";

export type UnclearDraftProps = {
  draft: TicketDraft;
  isPending: boolean;
  onLink: (ticketId: number) => void;
  onReopen: () => void;
};

// The answer of Odoo got lost: the user chooses the created ticket or opens the draft again.
export function UnclearDraft({ draft, isPending, onLink, onReopen }: UnclearDraftProps) {
  const { data: matches, error, reload } = useLoad("matches", () => loadDraftMatches(draft.id));
  const isReopenable = useIsPast(draft.reopenableAt);

  return (
    <>
      <Alert variant="warning">Odoo did not confirm whether the ticket was created. Is it one of these?</Alert>
      {Boolean(error) && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
      {!error && !matches && <Loading>Searching in Odoo …</Loading>}
      {matches?.length === 0 && <EmptyState>No matching ticket in Odoo.</EmptyState>}
      {matches && matches.length > 0 && (
        <CardList aria-label="Matching tickets">
          {matches.map((ticket) => (
            <CardListItem key={ticket.id}>
              <ListRow
                main={
                  <Ticket
                    size="default"
                    type={ticket.type}
                    title={ticket.title}
                    titleLang="de"
                    number={<TicketNumber number={ticket.number} />}
                    project={ticket.group}
                  />
                }
                actions={
                  <Button
                    size="small"
                    aria-label={`Use ${ticketTypeAbbreviation(ticket.type)} ${ticket.number}`}
                    disabled={isPending}
                    onClick={() => onLink(ticket.id)}
                  >
                    Use this ticket
                  </Button>
                }
              />
            </CardListItem>
          ))}
        </CardList>
      )}
      <ActionBar isStatic>
        <Button icon={RefreshCwIcon} disabled={isPending} onClick={reload}>
          Search again
        </Button>
        <Button icon={LockOpenIcon} disabled={isPending || !isReopenable} onClick={onReopen}>
          Edit draft again
        </Button>
        {!isReopenable && <ActionBarNote>Possible in a minute, Odoo may still be working.</ActionBarNote>}
      </ActionBar>
    </>
  );
}

// Whether a time has passed; changes by itself when it does.
function useIsPast(isoString: string | null): boolean {
  const [isPast, setIsPast] = useState(isoString === null);

  useEffect(() => {
    if (isoString === null) {
      return;
    }

    const timer = setTimeout(() => setIsPast(true), Math.max(0, new Date(isoString).getTime() - Date.now()));

    return () => clearTimeout(timer);
  }, [isoString]);

  return isPast;
}
