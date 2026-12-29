import { RefreshCwIcon } from "lucide-react";
import { useAsyncError, useRevalidator } from "react-router";
import { ActionBar } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { PageHeader, PageHeaderTitle } from "@/components/PageHeader/PageHeader";
import { Section } from "@/components/Section/Section";
import { ticketErrorMessage } from "@/lib/ticket-errors";

// Instead of a ticket or draft that could not be loaded; the errorElement of its <Await>.
export function LoadError({ title }: { title: string }) {
  const error = useAsyncError();
  const { revalidate, state } = useRevalidator();

  return (
    <>
      <PageHeader
        text={
          <>
            <BackLink to="/tickets">Tickets</BackLink>
            <PageHeaderTitle>{title}</PageHeaderTitle>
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
