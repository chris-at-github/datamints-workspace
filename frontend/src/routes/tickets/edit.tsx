import { Suspense } from "react";
import { Await, Navigate } from "react-router";
import { Loading } from "@/components/Loading/Loading";
import { Section } from "@/components/Section/Section";
import { defer } from "@/lib/defer";
import { loadTicketTexts } from "@/lib/ticket-texts";
import { getTicketKey, getTicketPath, loadTicket } from "@/lib/tickets";
import { TicketEditor } from "@/modules/TicketEdit/TicketEditor";
import { LoadError } from "./LoadError";
import { parseTicket } from "./parse-ticket";
import type { Route } from "./+types/edit";

export function clientLoader({ params }: Route.ClientLoaderArgs) {
  const ticket = parseTicket(params);

  return { key: getTicketKey(ticket), loaded: defer(Promise.all([loadTicket(ticket), loadTicketTexts(ticket)])) };
}

export default function EditTicketPage({ loaderData: { key, loaded } }: Route.ComponentProps) {
  return (
    <>
      <title>Edit ticket | Workspace</title>
      {/* Keyed, because the editor keeps the texts it started with. */}
      <Suspense
        key={key}
        fallback={
          <Section>
            <Loading>Loading ticket …</Loading>
          </Section>
        }
      >
        <Await resolve={loaded} errorElement={<LoadError title="Ticket" />}>
          {([ticket, texts]) =>
            // E.g. an old link: only active tickets of the own list can be changed.
            ticket.added && !ticket.archived ? (
              <TicketEditor ticket={ticket} texts={texts} />
            ) : (
              <Navigate to={getTicketPath(ticket)} replace />
            )
          }
        </Await>
      </Suspense>
    </>
  );
}
