import { useState } from "react";
import { Navigate, Outlet, useLocation } from "react-router";
import { hasSessionExpired, isNotAuthenticated, loadProfile, type LoginState } from "@/lib/session";
import { AppShell } from "@/modules/AppShell/AppShell";
import { ErrorPage } from "@/modules/ErrorPage/ErrorPage";
import { OdooKeyNotice } from "@/modules/OdooKeyNotice/OdooKeyNotice";
import type { Route } from "./+types/protected";

// Parent of all pages that need a login, see src/routes.ts.
export async function clientLoader() {
  return { profile: await loadProfile() };
}

// Also with every change of the page, at the same time as its own data. Otherwise a page without
// protected data would still open after the session has expired.
export function shouldRevalidate() {
  return true;
}

export default function Protected({ loaderData: { profile } }: Route.ComponentProps) {
  return (
    <AppShell profile={profile}>
      <OdooKeyNotice status={profile.odooKeyStatus} />
      <Outlet context={profile} />
    </AppShell>
  );
}

function LoginRedirect() {
  const { pathname, search, hash } = useLocation();
  // Created only once: Navigate starts again with every new state object, which would never end.
  const [state] = useState<LoginState>(() => ({
    returnTo: pathname + search + hash,
    isExpired: hasSessionExpired(),
  }));

  return <Navigate to="/login" replace state={state} />;
}

// Every error of a loader or an action below ends here, so a missing login is handled in one place.
export function ErrorBoundary({ error, loaderData }: Route.ErrorBoundaryProps) {
  if (isNotAuthenticated(error)) {
    return <LoginRedirect />;
  }

  return (
    <AppShell profile={loaderData?.profile}>
      <ErrorPage error={error} />
    </AppShell>
  );
}
