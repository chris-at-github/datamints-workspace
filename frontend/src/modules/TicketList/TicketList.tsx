import { ArchiveIcon, ArchiveRestoreIcon, Trash2Icon } from "lucide-react";
import { Suspense } from "react";
import { Await } from "react-router";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { Loading } from "@/components/Loading/Loading";
import { Tag } from "@/components/Tag/Tag";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { ticketTypeAbbreviation } from "@/components/TicketBadge/TicketBadge";
import { Time } from "@/components/Time/Time";
import { ticketCodeMessage } from "@/lib/ticket-errors";
import { getTicketKey, getTicketPath, type ListedTicket, type TicketList as TicketListData } from "@/lib/tickets";
import { useTicketActions } from "@/lib/use-ticket-actions";
import { DraftListRow } from "./DraftListRow";
import styles from "./TicketList.module.css";

export type TicketListProps = {
  // Not awaited by the page, because Odoo can take a while.
  list: Promise<TicketListData>;
  // Names the list for screen readers.
  label: string;
  isArchive?: boolean;
  emptyText: string;
};

// The own tickets and drafts or their archive, the latest activity first.
export function TicketList({ list, label, isArchive = false, emptyText }: TicketListProps) {
  return (
    <ListSection aria-label={label}>
      <Suspense fallback={<Loading>Loading …</Loading>}>
        <Await resolve={list}>
          {({ tickets, drafts, refreshError }) => (
            <>
              {refreshError && (
                <Alert variant="warning" role="status" className={styles.notice}>
                  {ticketCodeMessage(refreshError)} The list shows the last known values.
                </Alert>
              )}
              {tickets.length + drafts.length === 0 ? (
                <EmptyState>{emptyText}</EmptyState>
              ) : (
                <ListSectionPanel>
                  <CardList>
                    {[
                      ...tickets.map((ticket) => ({
                        key: getTicketKey(ticket),
                        lastActivityAt: ticket.lastActivityAt,
                        row: <TicketListRow ticket={ticket} isArchive={isArchive} />,
                      })),
                      ...drafts.map((draft) => ({
                        key: `draft-${draft.id}`,
                        lastActivityAt: draft.lastActivityAt,
                        row: <DraftListRow draft={draft} isArchive={isArchive} />,
                      })),
                    ]
                      .sort((first, second) => Date.parse(second.lastActivityAt) - Date.parse(first.lastActivityAt))
                      .map(({ key, row }) => (
                        <CardListItem key={key}>{row}</CardListItem>
                      ))}
                  </CardList>
                </ListSectionPanel>
              )}
            </>
          )}
        </Await>
      </Suspense>
    </ListSection>
  );
}

function TicketListRow({ ticket, isArchive }: { ticket: ListedTicket; isArchive: boolean }) {
  const { isPending, archive, restore, remove } = useTicketActions();
  const name = `${ticketTypeAbbreviation(ticket.type)} ${ticket.number}`;

  return (
    <ListRow
      main={
        <Ticket
          type={ticket.type}
          size="default"
          isMuted={isArchive || !ticket.available}
          title={ticket.title}
          titleLang="de"
          to={getTicketPath(ticket)}
          number={
            <TicketNumber
              number={ticket.number}
              // Odoo no longer shows an unavailable ticket.
              href={ticket.available ? ticket.odooUrl : undefined}
              label={`Open ${name} in Odoo (new tab)`}
            />
          }
          project={ticket.group}
          activity={<Time isoString={ticket.lastActivityAt} format="relative" />}
          meta={[
            ticket.stage && <Tag key="stage">{ticket.stage}</Tag>,
            !ticket.available && <Tag key="available">Not available in Odoo</Tag>,
            ticket.released && <Tag key="released">Released for Claude</Tag>,
            ticket.customerMessage && (
              <Tag key="message">{ticket.customerMessage === "waiting" ? "Message draft" : "Message unclear"}</Tag>
            ),
            ticket.hasUnpostedNotes && <Tag key="notes">Note not posted</Tag>,
            ticket.hasWaitingFiles && <Tag key="files">Files not transferred</Tag>,
          ].filter(Boolean)}
        />
      }
      actions={
        <>
          {isArchive ? (
            <Button
              size="small"
              icon={ArchiveRestoreIcon}
              aria-label={`Restore ${name}`}
              disabled={isPending}
              onClick={() => void restore(ticket)}
            >
              Restore
            </Button>
          ) : (
            <Button
              size="small"
              icon={ArchiveIcon}
              aria-label={`Archive ${name}`}
              disabled={isPending}
              onClick={() => void archive(ticket)}
            >
              Archive
            </Button>
          )}
          <Button.Icon
            size="small"
            variant="ghost"
            icon={Trash2Icon}
            aria-label={`Remove ${name} from the list`}
            data-tooltip="Remove from the list"
            data-tooltip-align="end"
            disabled={isPending}
            onClick={() => void remove(ticket, isArchive)}
          />
        </>
      }
    />
  );
}
