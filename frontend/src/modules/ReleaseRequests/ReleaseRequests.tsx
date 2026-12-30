import { useRef, useState } from "react";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { Choice, ChoiceGroup } from "@/components/Choice/Choice";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { Time } from "@/components/Time/Time";
import { rejectReleaseRequest, releaseRequestedTicket, type ReleaseRequest } from "@/lib/release-requests";
import { getTicketKey } from "@/lib/tickets";
import { useListChange } from "@/lib/use-list-change";
import { useReleaseRequests } from "@/lib/use-release-requests";

// The tickets Claude asks for; nothing without a request.
export function ReleaseRequests() {
  const { requests } = useReleaseRequests();
  const ref = useRef<HTMLDivElement>(null);

  return (
    // Stays without requests: it takes the focus when the row with the button is gone.
    <div ref={ref} tabIndex={-1}>
      {requests.length > 0 && (
      <ListSection heading="Claude asks for" count={requests.length} isCountPrimary>
        <ListSectionPanel>
          <CardList>
            {requests.map((request) => (
              <CardListItem key={request.id}>
                <RequestRow request={request} onAnswered={() => ref.current?.focus()} />
              </CardListItem>
            ))}
          </CardList>
        </ListSectionPanel>
      </ListSection>
      )}
    </div>
  );
}

type RequestRowProps = {
  request: ReleaseRequest;
  onAnswered: () => void;
};

function RequestRow({ request: { id, number, createdAt, tickets }, onAnswered }: RequestRowProps) {
  const { reload } = useReleaseRequests();
  const { isPending, run } = useListChange();
  const [chosenKey, setChosenKey] = useState("");
  const isAmbiguous = tickets.length > 1;
  const chosen = isAmbiguous ? tickets.find((ticket) => getTicketKey(ticket) === chosenKey) : tickets[0];

  async function answer(change: () => Promise<void>, title: string) {
    await run(change, { title });
    // Also after an error: the request may have expired or was answered in another tab.
    reload();
    onAnswered();
  }

  return (
    <ListRow
      main={
        <Ticket
          type={isAmbiguous ? undefined : tickets[0].type}
          size="default"
          title={isAmbiguous ? "Two tickets have this number" : tickets[0].title}
          titleLang={isAmbiguous ? undefined : "de"}
          number={<TicketNumber number={number} />}
          project={isAmbiguous ? undefined : tickets[0].group}
          activity={<Time isoString={createdAt} format="relative" />}
        />
      }
      actions={
        <>
          <Button
            size="small"
            variant="primary"
            aria-label={`Release ${number}`}
            disabled={isPending || !chosen}
            onClick={() => chosen && void answer(() => releaseRequestedTicket(id, chosen), "Released for Claude")}
          >
            Release
          </Button>
          <Button
            size="small"
            aria-label={`Reject ${number}`}
            disabled={isPending}
            onClick={() => void answer(() => rejectReleaseRequest(id), "Rejected")}
          >
            Reject
          </Button>
        </>
      }
      full={[
        isAmbiguous && (
          <ChoiceGroup key="choice" aria-label={`Choose the ticket for ${number}`}>
            {tickets.map((ticket) => (
              <Choice
                key={getTicketKey(ticket)}
                name={`release-request-${id}`}
                value={getTicketKey(ticket)}
                checked={getTicketKey(ticket) === chosenKey}
                disabled={isPending}
                onChange={() => setChosenKey(getTicketKey(ticket))}
              >
                <Ticket isInline type={ticket.type} size="small" title={ticket.title} titleLang="de" project={ticket.group} />
              </Choice>
            ))}
          </ChoiceGroup>
        ),
      ]}
    />
  );
}
