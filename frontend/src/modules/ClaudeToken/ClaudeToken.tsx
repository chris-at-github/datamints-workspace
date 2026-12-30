import { CopyIcon, KeyRoundIcon, Trash2Icon } from "lucide-react";
import { type ReactElement, useRef, useState } from "react";
import { ActionBar } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { MetaList, MetaListItem } from "@/components/MetaList/MetaList";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Status } from "@/components/Status/Status";
import { Time } from "@/components/Time/Time";
import { useToast } from "@/components/Toast/Toast";
import { createClaudeToken, loadClaudeToken, type NewClaudeToken, revokeClaudeToken } from "@/lib/claude";
import { errorMessage } from "@/lib/error-message";
import { useLoad } from "@/lib/use-load";
import styles from "./ClaudeToken.module.css";

const FALLBACK = "The token could not be loaded or changed.";

// Creates, replaces and revokes the token Claude Code signs in with.
export function ClaudeToken() {
  const { data: token, error: loadError, reload } = useLoad("claude-token", loadClaudeToken);
  const { showToast } = useToast();
  const [created, setCreated] = useState<NewClaudeToken | null>(null);
  const [isPending, setIsPending] = useState(false);
  const [actionError, setActionError] = useState<unknown>(null);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const error = actionError ?? loadError;

  async function run(change: () => Promise<void>) {
    setIsPending(true);
    setActionError(null);

    try {
      await change();
      // The button that had the focus may be gone.
      headingRef.current?.focus();
    } catch (reason) {
      setActionError(reason);
    }

    reload();
    setIsPending(false);
  }

  const create = () => run(async () => setCreated(await createClaudeToken()));

  const revoke = () =>
    run(async () => {
      await revokeClaudeToken();
      setCreated(null);
      showToast({ title: "Token revoked" });
    });

  return (
    <Section aria-labelledby="claude-heading">
      <SectionHeading id="claude-heading" ref={headingRef} tabIndex={-1}>
        Claude Code
      </SectionHeading>
      {token && (
        <MetaList className={styles.token__state}>
          <MetaListItem term="Token">
            {token.exists ? <Status>Active</Status> : <Status state="pending">Missing</Status>}
          </MetaListItem>
          {token.createdAt && (
            <MetaListItem term="Created">
              <Time isoString={token.createdAt} format="day" />
            </MetaListItem>
          )}
          {token.exists && (
            <MetaListItem term="Last used">
              {token.lastUsedAt ? <Time isoString={token.lastUsedAt} format="relative" /> : "Never"}
            </MetaListItem>
          )}
        </MetaList>
      )}
      <Panel className={styles.token}>
        {!token && !loadError && <Loading>Loading …</Loading>}
        {created && (
          <>
            <Alert variant="warning" role="status">
              Copy it now, it is shown only once.
            </Alert>
            <CopyField label="Command for the terminal" value={created.command} />
            <CopyField label="Token" value={created.token} />
          </>
        )}
        {Boolean(error) && <Alert variant="error">{errorMessage(error, {}, FALLBACK)}</Alert>}
        {token && (
          <ActionBar isStatic>
            {token.exists ? (
              <>
                <Confirmation
                  title="Replace the token?"
                  description="Claude Code cannot sign in anymore until it has the new one."
                  confirm={<Button variant="danger" icon={KeyRoundIcon} />}
                  confirmLabel="Replace"
                  trigger={<Button icon={KeyRoundIcon} disabled={isPending} />}
                  triggerLabel="Replace token"
                  onConfirm={() => void create()}
                />
                <Confirmation
                  title="Revoke the token?"
                  description="Claude Code cannot sign in anymore."
                  confirm={<Button variant="danger" icon={Trash2Icon} />}
                  confirmLabel="Revoke"
                  trigger={<Button variant="ghost" icon={Trash2Icon} disabled={isPending} />}
                  triggerLabel="Revoke"
                  onConfirm={() => void revoke()}
                />
              </>
            ) : (
              <Button variant="primary" icon={KeyRoundIcon} isLoading={isPending} onClick={() => void create()}>
                Create token
              </Button>
            )}
          </ActionBar>
        )}
      </Panel>
    </Section>
  );
}

function CopyField({ label, value }: { label: string; value: string }) {
  const { showToast } = useToast();

  async function copy() {
    try {
      await navigator.clipboard.writeText(value);
      showToast({ title: "Copied" });
    } catch {
      showToast({ title: "The browser did not allow copying", type: "error" });
    }
  }

  return (
    <Field>
      <Field.Label>{label}</Field.Label>
      <div className={styles.token__copy}>
        <Field.Control readOnly value={value} onFocus={(event) => event.currentTarget.select()} />
        <Button icon={CopyIcon} aria-label={`Copy ${label.toLowerCase()}`} onClick={() => void copy()}>
          Copy
        </Button>
      </div>
    </Field>
  );
}

type ConfirmationProps = {
  title: string;
  description: string;
  trigger: ReactElement;
  triggerLabel: string;
  confirm: ReactElement;
  confirmLabel: string;
  onConfirm: () => void;
};

function Confirmation({ title, description, trigger, triggerLabel, confirm, confirmLabel, onConfirm }: ConfirmationProps) {
  return (
    <AlertDialog>
      <AlertDialog.Trigger render={trigger}>{triggerLabel}</AlertDialog.Trigger>
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>{title}</AlertDialog.Title>
          <AlertDialog.Description>{description}</AlertDialog.Description>
          <AlertDialog.Close />
        </AlertDialog.Header>
        <AlertDialog.Footer>
          <AlertDialog.Close>Cancel</AlertDialog.Close>
          <AlertDialog.Close render={confirm} onClick={onConfirm}>
            {confirmLabel}
          </AlertDialog.Close>
        </AlertDialog.Footer>
      </AlertDialog.Popup>
    </AlertDialog>
  );
}
