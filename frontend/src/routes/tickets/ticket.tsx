import { RefreshCwIcon } from "lucide-react";
import { Suspense } from "react";
import { Await, data, useAsyncError, useRevalidator } from "react-router";
import { ActionBar } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { Loading } from "@/components/Loading/Loading";
import { PageHeader, PageHeaderTitle } from "@/components/PageHeader/PageHeader";
import { Section } from "@/components/Section/Section";
import { defer } from "@/lib/defer";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { getTicketKey, loadTicket, type TicketKey } from "@/lib/tickets";
import { TicketDetail } from "@/modules/TicketDetail/TicketDetail";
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
        <Await resolve={details} errorElement={<TicketError />}>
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

function TicketError() {
  const error = useAsyncError();
  const { revalidate, state } = useRevalidator();

  return (
    <>
      <PageHeader
        text={
          <>
            <BackLink to="/tickets">Tickets</BackLink>
            <PageHeaderTitle>Ticket</PageHeaderTitle>
          </>
        }
      />
      <Section isTight aria-label="Problem">
        <Alert variant="error">{ticketErrorMessage(error)}</Alert>
        <ActionBar>
          <Button icon={RefreshCwIcon} isLoading={state === "loading"} onClick={() => void revalidate()}>
            Reload
          </Button>
        </ActionBar>
      </Section>
    </>
  );
}
