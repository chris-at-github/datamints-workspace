import type { ReactNode } from "react";
import { Links, Outlet, Scripts, ScrollRestoration } from "react-router";
import "@/styles/application.css";
import { Loading } from "@/components/Loading/Loading";
import { Section } from "@/components/Section/Section";
import { ToastProvider } from "@/components/Toast/Toast";
import { AppShell } from "@/modules/AppShell/AppShell";
import { ErrorPage } from "@/modules/ErrorPage/ErrorPage";
import type { Route } from "./+types/root";

// The HTML document around every page. The build renders it once into index.html.
export function Layout({ children }: { children: ReactNode }) {
  return (
    <html lang="en">
      <head>
        <meta charSet="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <link rel="icon" href="/favicon.svg" type="image/svg+xml" />
        <Links />
      </head>
      <body>
        {children}
        <ScrollRestoration />
        <Scripts />
      </body>
    </html>
  );
}

export default function Root() {
  return (
    <ToastProvider>
      <Outlet />
    </ToastProvider>
  );
}

// Part of index.html: visible until the scripts and the data of the first page are loaded.
// Without the app frame, because the first page can also be the login.
export function HydrateFallback() {
  return (
    <main className="page">
      <Section>
        <Loading>Loading …</Loading>
      </Section>
    </main>
  );
}

export function ErrorBoundary({ error }: Route.ErrorBoundaryProps) {
  return (
    <AppShell>
      <ErrorPage error={error} />
    </AppShell>
  );
}
