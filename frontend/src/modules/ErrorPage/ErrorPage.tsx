import { isRouteErrorResponse, Link } from "react-router";
import { Alert } from "@/components/Alert/Alert";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { PageHeader } from "@/components/PageHeader/PageHeader";
import { Section } from "@/components/Section/Section";
import { ApiUnreachableError } from "@/lib/api";

// Shown instead of a page: unknown path, or an error a page did not handle itself.
export function ErrorPage({ error }: { error: unknown }) {
  const isNotFound = isRouteErrorResponse(error) && error.status === 404;
  const title = isNotFound ? "Page not found" : "Something went wrong";

  return (
    <>
      <title>{`${title} | Workspace`}</title>
      <PageHeader title={title} />
      <Section isTight aria-label={title}>
        {isNotFound ? (
          <EmptyState>
            This page does not exist. <Link to="/">Go to the start page</Link>
          </EmptyState>
        ) : (
          <Alert variant="error">
            {error instanceof ApiUnreachableError ? "The API does not respond." : "The page could not be shown."} Reload
            the page to try again.
          </Alert>
        )}
      </Section>
    </>
  );
}
