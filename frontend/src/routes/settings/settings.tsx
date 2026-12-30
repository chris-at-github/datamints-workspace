import { useEffect, useEffectEvent, useRef } from "react";
import { data, useFetcher } from "react-router";
import { ActionBar } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Field } from "@/components/Field";
import { MetaList, MetaListItem } from "@/components/MetaList/MetaList";
import { PageHeader } from "@/components/PageHeader/PageHeader";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Status } from "@/components/Status/Status";
import { useToast } from "@/components/Toast/Toast";
import { apiRequest } from "@/lib/api";
import { errorMessage } from "@/lib/error-message";
import { useProfile } from "@/lib/use-profile";
import { ClaudeToken } from "@/modules/ClaudeToken/ClaudeToken";
import type { Route } from "./+types/settings";
import styles from "./settings.module.css";

// Answer of GET /api/odoo/status.
type OdooConnection = {
  status: "connected" | "key_missing" | "key_rejected" | "unreachable";
};

const ODOO_UNREACHABLE = "Odoo does not respond. Try again in a moment.";

const SAVE_ERRORS = {
  odoo_key_malformed: "The API key is empty or contains invalid characters.",
  odoo_key_rejected: "Odoo rejects this API key.",
  odoo_key_of_other_user: "This API key belongs to another user.",
  odoo_unreachable: ODOO_UNREACHABLE,
};

const CHECK_ERRORS = {
  key_missing: "Your Odoo API key is missing.",
  key_rejected: "Odoo no longer accepts your API key.",
  unreachable: ODOO_UNREACHABLE,
};

async function saveKey(apiKey: string) {
  try {
    await apiRequest("/me/odoo-key", { method: "PUT", body: { apiKey } });
  } catch (error) {
    return data({ error: errorMessage(error, SAVE_ERRORS, "The API key could not be saved.") }, 400);
  }

  return { success: "API key saved" };
}

async function checkConnection() {
  try {
    const { status } = await apiRequest<OdooConnection>("/odoo/status");

    // Without an error status, because the check can change the state of the key in the profile.
    return status === "connected" ? { success: "Connected to Odoo" } : { error: CHECK_ERRORS[status] };
  } catch (error) {
    return data({ error: errorMessage(error, {}, "The connection could not be checked.") }, 400);
  }
}

// React Router loads the profile again after a successful action.
export async function clientAction({ request }: Route.ClientActionArgs) {
  const form = await request.formData();

  return form.get("intent") === "check" ? checkConnection() : saveKey(String(form.get("apiKey")));
}

export default function Settings() {
  const { name, email, odooKeyStatus } = useProfile();
  const { showToast } = useToast();
  const formRef = useRef<HTMLFormElement>(null);
  // One fetcher for both actions, so only the latest result is visible.
  const fetcher = useFetcher<{ success?: string; error?: string }>();
  const isLoading = fetcher.state !== "idle";
  const intent = fetcher.formData?.get("intent");
  const result = fetcher.data;

  // Reads the current showToast without running the effect again, only a new result does that.
  const handleSuccess = useEffectEvent((title: string) => {
    formRef.current?.reset();
    showToast({ title });
  });

  useEffect(() => {
    if (result?.success) {
      handleSuccess(result.success);
    }
  }, [result]);

  return (
    <>
      <title>Settings | Workspace</title>
      <PageHeader title="Settings" />
      <MetaList>
        <MetaListItem term="Name">{name}</MetaListItem>
        {email && <MetaListItem term="Email">{email}</MetaListItem>}
        <MetaListItem term="Odoo API key">
          {odooKeyStatus === "valid" && <Status>Stored</Status>}
          {odooKeyStatus === "missing" && <Status state="pending">Missing</Status>}
          {odooKeyStatus === "rejected" && <Status state="revoked">Rejected by Odoo</Status>}
        </MetaListItem>
      </MetaList>
      <Section aria-labelledby="odoo-key-heading">
        <SectionHeading id="odoo-key-heading">Odoo API key</SectionHeading>
        <Panel className={styles.settings__panel}>
          <fetcher.Form method="post" ref={formRef} className={styles.settings__form}>
            <Field>
              <Field.Label>{odooKeyStatus === "missing" ? "API key" : "New API key"}</Field.Label>
              <Field.Hint>In Odoo: My Profile, Account Security, New API Key</Field.Hint>
              <Field.Control name="apiKey" type="password" autoComplete="off" required />
            </Field>
            {!isLoading && result?.error && <Alert variant="error">{result.error}</Alert>}
            <ActionBar>
              <Button type="submit" variant="primary" isLoading={isLoading && intent !== "check"} disabled={isLoading}>
                Save
              </Button>
              {odooKeyStatus !== "missing" && (
                <Button
                  isLoading={isLoading && intent === "check"}
                  disabled={isLoading}
                  onClick={() => fetcher.submit({ intent: "check" }, { method: "post" })}
                >
                  Check connection
                </Button>
              )}
            </ActionBar>
          </fetcher.Form>
        </Panel>
      </Section>
      <ClaudeToken />
    </>
  );
}
