import { RefreshCwIcon } from "lucide-react";
import { useRevalidator } from "react-router";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { MetaList, MetaListItem } from "@/components/MetaList/MetaList";
import { PageHeader } from "@/components/PageHeader/PageHeader";
import { Section } from "@/components/Section/Section";
import { Status } from "@/components/Status/Status";
import { loadHealth } from "@/lib/health";
import type { Route } from "./+types/home";

export async function clientLoader() {
  return { health: await loadHealth() };
}

export default function Home({ loaderData: { health } }: Route.ComponentProps) {
  const { revalidate, state } = useRevalidator();

  return (
    <>
      <title>Workspace</title>
      <PageHeader
        title="Workspace"
        actions={
          <Button icon={RefreshCwIcon} isLoading={state === "loading"} onClick={() => revalidate()}>
            Reload
          </Button>
        }
      />
      <MetaList>
        <MetaListItem term="API">
          {health ? <Status>Available</Status> : <Status state="revoked">Not reachable</Status>}
        </MetaListItem>
        <MetaListItem term="Database">
          {!health && "Unknown"}
          {health?.database === true && <Status>Available</Status>}
          {health?.database === false && <Status state="revoked">Not reachable</Status>}
        </MetaListItem>
      </MetaList>
      {!health?.healthy && (
        <Section isTight aria-label="Problem">
          <Alert variant="error">
            {health ? "The API cannot reach its database." : "The API does not respond."} Try again in a moment.
          </Alert>
        </Section>
      )}
    </>
  );
}
