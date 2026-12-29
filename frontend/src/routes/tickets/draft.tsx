import { Suspense } from "react";
import { Await, data } from "react-router";
import { Loading } from "@/components/Loading/Loading";
import { Section } from "@/components/Section/Section";
import { defer } from "@/lib/defer";
import { loadDraft } from "@/lib/ticket-drafts";
import { TicketDraftEditor } from "@/modules/TicketDraft/TicketDraftEditor";
import { LoadError } from "./LoadError";
import type { Route } from "./+types/draft";

export function clientLoader({ params: { id } }: Route.ClientLoaderArgs) {
  if (!/^[1-9]\d{0,8}$/.test(id)) {
    throw data(null, 404);
  }

  return { id, draft: defer(loadDraft(Number(id))) };
}

export default function DraftPage({ loaderData: { id, draft } }: Route.ComponentProps) {
  return (
    <>
      <title>Draft | Workspace</title>
      {/* Keyed, because the editor keeps the draft it started with. */}
      <Suspense
        key={id}
        fallback={
          <Section>
            <Loading>Loading draft …</Loading>
          </Section>
        }
      >
        <Await resolve={draft} errorElement={<LoadError title="Draft" />}>
          {(loaded) => <TicketDraftEditor draft={loaded} />}
        </Await>
      </Suspense>
    </>
  );
}
