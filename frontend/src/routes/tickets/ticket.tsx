import { Suspense } from "react";
import { Await } from "react-router";
import { Loading } from "@/components/Loading/Loading";
import { Section } from "@/components/Section/Section";
import { defer } from "@/lib/defer";
import { getTicketKey, loadTicket } from "@/lib/tickets";
import { TicketDetail } from "@/modules/TicketDetail/TicketDetail";
import { LoadError } from "./LoadError";
import { parseTicket } from "./parse-ticket";
import type { Route } from "./+types/ticket";

export function clientLoader({ params }: Route.ClientLoaderArgs) {
  const ticket = parseTicket(params);

  return { key: getTicketKey(ticket), details: defer(loadTicket(ticket)) };
}

export default function TicketPage({ loaderData: { key, details } }: Route.ComponentProps) {
  return (
    <>
      <title>Ticket | Workspace</title>
      {/* Keyed, so another ticket does not start with the opened sections of the last one. */}
      <Suspense key={key} fallback={<TicketLoading />}>
        <Await resolve={details} errorElement={<LoadError title="Ticket" />}>
          {(ticket) => <TicketDetail ticket={ticket} />}
        </Await>
      </Suspense>
    </>
  );
}

function TicketLoading() {
  return (
    <Section>
      <Loading>Loading ticket …</Loading>
    </Section>
  );
}
