import { data, redirect, useFetcher, useLocation } from "react-router";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Field } from "@/components/Field";
import { PageHeaderTitle } from "@/components/PageHeader/PageHeader";
import { Panel } from "@/components/Panel/Panel";
import { mergeClassName } from "@/lib/class-names";
import { errorMessage } from "@/lib/error-message";
import { loadProfile, type LoginState, signIn } from "@/lib/session";
import type { Route } from "./+types/login";
import styles from "./login.module.css";

const ERROR_MESSAGES = {
  invalid_credentials: "The user name or the password is wrong.",
  external_user: "Portal users cannot sign in.",
  two_factor_not_supported: "Accounts with two-factor authentication are not supported.",
  too_many_attempts: "Too many failed attempts. Try again in a minute.",
  odoo_unreachable: "Odoo does not respond. Try again in a moment.",
};

export async function clientLoader() {
  const isSignedIn = await loadProfile().then(
    () => true,
    // Also if the API does not respond: the form then shows the error.
    () => false,
  );

  return isSignedIn ? redirect("/") : null;
}

export async function clientAction({ request }: Route.ClientActionArgs) {
  const form = await request.formData();

  try {
    await signIn(String(form.get("username")), String(form.get("password")));
  } catch (error) {
    // The status keeps React Router from loading the page data again.
    return data({ error: errorMessage(error, ERROR_MESSAGES, "The sign-in failed. Try again later.") }, 400);
  }

  return redirect(String(form.get("returnTo")));
}

export default function Login() {
  const state = useLocation().state as LoginState | null;
  // Unlike a navigation, a fetcher keeps the state of the history entry after a failed attempt.
  const fetcher = useFetcher<typeof clientAction>();
  const isLoading = fetcher.state !== "idle";
  const error = isLoading ? undefined : fetcher.data?.error;

  return (
    <main className={mergeClassName("page", styles.login)} data-theme="default">
      <title>Sign in | Workspace</title>
      <Panel className={styles.login__panel}>
        <PageHeaderTitle>Sign in to Workspace</PageHeaderTitle>
        {state?.isExpired && !fetcher.data && <Alert role="status">Your session has expired.</Alert>}
        {error && <Alert variant="error">{error}</Alert>}
        <fetcher.Form method="post" className={styles.login__form}>
          <input type="hidden" name="returnTo" value={state?.returnTo ?? "/"} />
          <Field>
            <Field.Label>Odoo user name</Field.Label>
            <Field.Control name="username" autoComplete="username" autoCapitalize="none" spellCheck={false} required />
          </Field>
          <Field>
            <Field.Label>Password</Field.Label>
            <Field.Control name="password" type="password" autoComplete="current-password" required />
          </Field>
          <Button type="submit" variant="primary" isLoading={isLoading}>
            Sign in
          </Button>
        </fetcher.Form>
      </Panel>
    </main>
  );
}
