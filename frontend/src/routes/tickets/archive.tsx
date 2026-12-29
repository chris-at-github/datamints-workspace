import { BackLink } from "@/components/BackLink/BackLink";
import { PageHeader, PageHeaderTitle } from "@/components/PageHeader/PageHeader";
import { defer } from "@/lib/defer";
import { loadTicketList } from "@/lib/tickets";
import { TicketList } from "@/modules/TicketList/TicketList";
import type { Route } from "./+types/archive";

export function clientLoader() {
  return { list: defer(loadTicketList(true)) };
}

export default function TicketArchive({ loaderData: { list } }: Route.ComponentProps) {
  return (
    <>
      <title>Ticket archive | Workspace</title>
      <PageHeader
        text={
          <>
            <BackLink to="/tickets">Tickets</BackLink>
            <PageHeaderTitle>Archive</PageHeaderTitle>
          </>
        }
      />
      <TicketList list={list} label="Archived tickets" isArchive emptyText="No archived tickets." />
    </>
  );
}
