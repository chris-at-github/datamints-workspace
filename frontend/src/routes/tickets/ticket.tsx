import { Suspense } from "react";
import { Await, data } from "react-router";
import { Loading } from "@/components/Loading/Loading";
import { Section } from "@/components/Section/Section";
import { defer } from "@/lib/defer";
import { getTicketKey, loadTicket, type TicketKey } from "@/lib/tickets";
import { TicketDetail } from "@/modules/TicketDetail/TicketDetail";
import { LoadError } from "./LoadError";
import type { Route } from "./+types/ticket";

function parseTicket({ type, id }: Route.ClientLoaderArgs["params"]): TicketKey {
  if ((type !== "helpdesk" && type !== "project") || !/^[1-9]\d{0,8}$/.test(id)) {
    throw data(null, 404);
  }

  return { type, id: Number(id) };
}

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
