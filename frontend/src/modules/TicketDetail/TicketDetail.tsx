import { ArchiveIcon, ArchiveRestoreIcon, PlusIcon, Trash2Icon } from "lucide-react";
import { Link } from "react-router";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { DetailHeader } from "@/components/DetailHeader/DetailHeader";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { MetaList, MetaListItem } from "@/components/MetaList/MetaList";
import { Section } from "@/components/Section/Section";
import { Tag } from "@/components/Tag/Tag";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { ticketTypeAbbreviation } from "@/components/TicketBadge/TicketBadge";
import { getTicketPath, type RelatedTicket, type TicketDetails } from "@/lib/tickets";
import { useTicketActions } from "@/lib/use-ticket-actions";
import { TicketConversation } from "./TicketConversation";
import { TicketDescription } from "./TicketDescription";

// Only project tasks have a parent and subtasks.
const getTaskPath = ({ id }: RelatedTicket) => getTicketPath({ type: "project", id });

// A ticket as Odoo has it, also one that is not in the own list.
export function TicketDetail({ ticket }: { ticket: TicketDetails }) {
  const { isPending, add, archive, restore, remove } = useTicketActions();
  const name = `${ticketTypeAbbreviation(ticket.type)} ${ticket.number}`;

  return (
    <>
      <DetailHeader
        back={<BackLink to={ticket.archived ? "/tickets/archive" : "/tickets"}>{ticket.archived ? "Archive" : "Tickets"}</BackLink>}
        ticket={
          <Ticket
            type={ticket.type}
            size="large"
            title={ticket.title}
            titleAs="h1"
            titleLang="de"
            number={<TicketNumber number={ticket.number} href={ticket.odooUrl} label={`Open ${name} in Odoo (new tab)`} />}
            project={ticket.group}
          />
        }
        actions={
          <>
            {!ticket.added && (
              <Button variant="primary" icon={PlusIcon} disabled={isPending} onClick={() => void add(ticket)}>
                Add
              </Button>
            )}
            {ticket.added && !ticket.archived && (
              <Button icon={ArchiveIcon} disabled={isPending} onClick={() => void archive(ticket)}>
                Archive
              </Button>
            )}
            {ticket.archived && (
              <Button icon={ArchiveRestoreIcon} disabled={isPending} onClick={() => void restore(ticket)}>
                Restore
              </Button>
            )}
            {ticket.added && (
              <Button
                variant="ghost"
                icon={Trash2Icon}
                disabled={isPending}
                onClick={() => void remove(ticket, ticket.archived)}
              >
                Remove
              </Button>
            )}
          </>
        }
      />
      <MetaList>
        <MetaListItem term="Stage">{ticket.stage || "None"}</MetaListItem>
        {ticket.parent && (
          <MetaListItem term="Parent task">
            <Link to={getTaskPath(ticket.parent)} lang="de">
              {ticket.parent.number} {ticket.parent.title}
            </Link>
          </MetaListItem>
        )}
      </MetaList>
      <Section aria-label="Descriptions">
        <TicketDescription ticket={ticket} field="public" heading="Description" />
        <TicketDescription ticket={ticket} field="internal" heading="Internal description" />
      </Section>
      {ticket.subtasks.length > 0 && (
        <ListSection heading="Subtasks" count={ticket.subtasks.length}>
          <ListSectionPanel>
            <CardList>
              {ticket.subtasks.map((subtask) => (
                <CardListItem key={subtask.id}>
                  <ListRow
                    main={
                      <Ticket
                        size="default"
                        title={subtask.title}
                        titleLang="de"
                        to={getTaskPath(subtask)}
                        number={<TicketNumber number={subtask.number} />}
                        meta={subtask.stage ? [<Tag key="stage">{subtask.stage}</Tag>] : []}
                      />
                    }
                  />
                </CardListItem>
              ))}
            </CardList>
          </ListSectionPanel>
        </ListSection>
      )}
      <TicketConversation ticket={ticket} />
    </>
  );
}
