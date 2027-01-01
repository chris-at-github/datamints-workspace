import { RefreshCwIcon, SaveIcon, SendIcon, SparklesIcon, Trash2Icon, Undo2Icon } from "lucide-react";
import { type RefObject, useId, useRef, useState } from "react";
import { ActionBar, ActionBarNote, ActionBarSpacer } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { Composer, ComposerColumns, ComposerGroup, ComposerHeader, ComposerToolbar } from "@/components/Composer/Composer";
import { Field } from "@/components/Field";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { useToast } from "@/components/Toast/Toast";
import { type CustomerMessage, loadCustomerMessage, loadSending } from "@/lib/customer-messages";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { MAX_TEXT_LENGTH } from "@/lib/ticket-drafts";
import { applyStageDecision, type StageDecision, type StageProblem } from "@/lib/ticket-stages";
import type { TicketConversation, TicketDetails } from "@/lib/tickets";
import { useIsPast } from "@/lib/use-is-past";
import { useLoad } from "@/lib/use-load";
import { useLeaveGuard } from "@/lib/use-leave-guard";
import { DiscardDialog } from "@/modules/DiscardDialog/DiscardDialog";
import { StageChoice } from "@/modules/TicketStage/StageChoice";
import { ImproveMessageDialog } from "./ImproveMessageDialog";
import { MessageAttachments } from "./MessageAttachments";
import { MessagePreview, useMessagePreview } from "./MessagePreview";
import { MessageRecipients } from "./MessageRecipients";
import { SendMessageDialog } from "./SendMessageDialog";
import { useMessageDraft } from "./use-message-draft";

export type MessageDraftProps = {
  ref: RefObject<HTMLElement | null>;
  ticket: TicketDetails;
  message: CustomerMessage;
  // Undefined while it loads.
  conversation: TicketConversation | undefined;
  // An active ticket of the own list.
  canChange: boolean;
  // Gets the focus when the draft is gone.
  finalFocusRef: RefObject<HTMLElement | null>;
  onChange: (message: CustomerMessage | null) => void;
  // The message is in Odoo.
  onSent: (stageProblem: StageProblem | null) => void;
  // The attachments in Odoo may have changed.
  onReload: () => void;
};

// The message the user prepares for the customer. Nothing leaves the workspace before the send dialog.
export function MessageDraft({ ref, ticket, message, conversation, canChange, finalFocusRef, onChange, onSent, onReload }: MessageDraftProps) {
  const { showToast } = useToast();
  const headingId = useId();
  const sendButtonRef = useRef<HTMLButtonElement>(null);
  const draft = useMessageDraft({ ticket, message, attachments: conversation?.attachments, onChange });
  const [dialog, setDialog] = useState<"improve" | "send" | null>(null);
  const isWaiting = message.state === "waiting";
  const isCheckable = useIsPast(message.checkableAt);
  const isBusy = draft.isPending || draft.upload.isUploading;
  const isLocked = !canChange || !isWaiting || isBusy || draft.conflict !== null;
  const attachments = conversation?.attachments ?? [];
  const canPrepare = canChange && isWaiting;
  const isEmpty = draft.text.trim() === "";
  const preview = useMessagePreview(draft.text);
  const hasForbiddenFormat = (preview.preview?.forbidden.length ?? 0) > 0;
  // Recipients and stages as Odoo has them now. The send dialog reads them again.
  const sending = useLoad(canPrepare ? "sending" : null, () => loadSending(message.id));
  const [stageDecision, setStageDecision] = useState<StageDecision | null>(null);
  // What keeps the message from being sent.
  const blockers = [
    isEmpty && "enter a text",
    hasForbiddenFormat && "fix the format",
    sending.data?.recipients.length === 0 && "add recipients in Odoo",
  ].filter(Boolean);
  const note = blockers.length > 0 ? `To send: ${blockers.join(", ")}` : draft.hasEdits ? "Unsaved changes" : "";

  function reload() {
    sending.reload();
    onReload();
  }

  function handleSent(stageProblem: StageProblem | null) {
    showToast({ title: "Message sent" });
    onSent(stageProblem);
  }

  // What the dialog shows is always the stored draft.
  async function openSending() {
    if (!draft.needsSave || (await draft.save())) {
      setDialog("send");
      // Save may have dropped an attachment that is gone.
      sending.reload();
    }
  }

  // The button that had the focus is disabled afterwards.
  async function saveAndFocus(save: () => Promise<boolean>) {
    // The version of the AI can bring another proposal.
    if (await save()) {
      sending.reload();
    }

    ref.current?.focus({ preventScroll: true });
  }

  async function handleUndo(discardChanges: boolean) {
    if (await draft.undo(discardChanges)) {
      showToast({ title: "Change undone" });
      // The earlier proposal counts again.
      setStageDecision(null);
      sending.reload();
    }

    // The button is gone.
    ref.current?.focus({ preventScroll: true });
  }

  async function handleCheck() {
    const result = await draft.check();

    if (result?.sent) {
      handleSent(result.stageProblem);
    } else if (result) {
      showToast({ title: "The message did not arrive", description: "You can edit and send it again." });
      ref.current?.focus();
    }
  }

  async function handleCloseSending(error: unknown) {
    setDialog(null);

    if (error !== null) {
      draft.setError(error);
      // It may be unclear now.
      onChange(await loadCustomerMessage(ticket).catch(() => message));
      // The buttons can be others now.
      ref.current?.focus({ preventScroll: true });
    }

    reload();
  }

  async function handleConflict(keepsText: boolean) {
    await draft.resolveConflict(keepsText);
    sending.reload();
    // The button that had the focus is gone.
    ref.current?.focus({ preventScroll: true });
  }

  return (
    <Section ref={ref} aria-labelledby={headingId} tabIndex={-1}>
      <Panel>
        <ComposerHeader>
          <SectionHeading id={headingId}>Message draft</SectionHeading>
        </ComposerHeader>
        <Composer>
          {draft.conflict && (
            <>
              <Alert variant="error">
                {draft.conflict.latest ? "Not saved. The draft was changed elsewhere." : "The draft was sent or discarded elsewhere."}
              </Alert>
              <ActionBar isStatic>
                {draft.hasEdits && canChange && (
                  <Button disabled={draft.isPending} onClick={() => void handleConflict(true)}>
                    Keep my text
                  </Button>
                )}
                <Button disabled={draft.isPending} onClick={() => void handleConflict(false)}>
                  {draft.conflict.latest ? "Load new version" : "Close draft"}
                </Button>
              </ActionBar>
            </>
          )}
          {!isWaiting && <Alert variant="warning">Odoo did not confirm whether the message arrived. It is not sent twice.</Alert>}
          <ComposerColumns>
            <Field>
              <Field.Label>Message</Field.Label>
              <Field.Textarea
                lang="de"
                maxLength={MAX_TEXT_LENGTH}
                readOnly={isLocked}
                value={draft.text}
                onValueChange={draft.setText}
              />
            </Field>
            <MessagePreview {...preview} />
          </ComposerColumns>
          {canPrepare && (
            <ComposerGroup>
              <ComposerToolbar>
                <Button size="small" variant="ghost" icon={RefreshCwIcon} disabled={isLocked} onClick={reload}>
                  Reload
                </Button>
              </ComposerToolbar>
              <ComposerColumns>
                <MessageRecipients recipients={sending.data?.recipients} error={sending.error} />
                <MessageAttachments
                  attachments={attachments}
                  chosenIds={draft.attachmentIds}
                  files={message.files}
                  failures={draft.upload.failures}
                  isLocked={isLocked}
                  isUploading={draft.upload.isUploading}
                  onChoose={draft.setAttachmentIds}
                  onAdd={(files) => void draft.addFiles(files)}
                  onRemove={async (file) => void (await draft.removeFile(file))}
                />
              </ComposerColumns>
            </ComposerGroup>
          )}
          {canPrepare && sending.data && sending.data.stage.options.length > 0 && (
            <ComposerGroup>
              <StageChoice
                label="Stage after sending"
                value={applyStageDecision(sending.data.stage, stageDecision)}
                disabled={isLocked}
                onChange={(chosen) => setStageDecision({ chosen })}
              />
            </ComposerGroup>
          )}
          {draft.error !== null && <Alert variant="error">{ticketErrorMessage(draft.error)}</Alert>}
          {isWaiting ? (
            <ActionBar isStatic>
              {canChange && (
                <>
                  <Button
                    ref={sendButtonRef}
                    variant="primary"
                    icon={SendIcon}
                    disabled={isLocked || isEmpty || hasForbiddenFormat}
                    onClick={() => void openSending()}
                  >
                    Send …
                  </Button>
                  <Button icon={SaveIcon} disabled={isLocked || !draft.needsSave || isEmpty || hasForbiddenFormat} onClick={() => void saveAndFocus(draft.save)}>
                    Save
                  </Button>
                  <Button icon={SparklesIcon} disabled={isLocked || isEmpty} onClick={() => setDialog("improve")}>
                    Improve …
                  </Button>
                  <ActionBarNote>{note}</ActionBarNote>
                </>
              )}
              <ActionBarSpacer />
              {canChange && message.undoable && (
                <UndoChange
                  disabled={isLocked}
                  losesChanges={draft.hasEdits || !message.lastChangedByAssistant}
                  onUndo={(discardChanges) => void handleUndo(discardChanges)}
                />
              )}
              <DiscardMessage disabled={isBusy || draft.conflict !== null} onDiscard={() => void draft.discard()} />
            </ActionBar>
          ) : (
            <ActionBar isStatic>
              <Button icon={RefreshCwIcon} isLoading={draft.isPending} disabled={!isCheckable} onClick={() => void handleCheck()}>
                Check again
              </Button>
              {!isCheckable && <ActionBarNote>Possible in a minute, Odoo may still be working.</ActionBarNote>}
            </ActionBar>
          )}
        </Composer>
      </Panel>
      {draft.hasEdits && <LeaveGuard />}
      {dialog === "improve" && (
        <ImproveMessageDialog
          ticket={ticket}
          text={draft.text}
          files={[...attachments.filter(({ id }) => draft.attachmentIds.includes(id)), ...message.files].map(({ name }) => name)}
          isConversationTooLong={conversation?.isTooLongForAi ?? false}
          onApply={(suggestion) => {
            setDialog(null);
            // Its proposal replaces an earlier choice.
            setStageDecision(null);
            void saveAndFocus(() => draft.apply(suggestion));
          }}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === "send" && (
        <SendMessageDialog
          id={message.id}
          odooUrl={ticket.odooUrl}
          stageDecision={stageDecision}
          onDecideStage={setStageDecision}
          openerRef={sendButtonRef}
          finalFocusRef={finalFocusRef}
          onSent={handleSent}
          onClose={(error) => void handleCloseSending(error)}
        />
      )}
    </Section>
  );
}

// Only mounted with unsaved changes, React Router allows one blocker at a time.
function LeaveGuard() {
  const { blocker } = useLeaveGuard(true);

  return (
    <DiscardDialog
      open={blocker.state === "blocked"}
      description="The message draft has unsaved changes."
      onCancel={() => blocker.reset?.()}
      onDiscard={() => blocker.proceed?.()}
    />
  );
}

type UndoChangeProps = {
  disabled: boolean;
  // The user has changed the draft since.
  losesChanges: boolean;
  onUndo: (discardChanges: boolean) => void;
};

// Takes back the last change of the assistant, and asks first if own changes would be lost.
function UndoChange({ disabled, losesChanges, onUndo }: UndoChangeProps) {
  const label = "Undo assistant change";

  if (!losesChanges) {
    return (
      <Button variant="ghost" icon={Undo2Icon} disabled={disabled} onClick={() => onUndo(false)}>
        {label}
      </Button>
    );
  }

  return (
    <AlertDialog>
      <AlertDialog.Trigger render={<Button variant="ghost" icon={Undo2Icon} />} disabled={disabled}>
        {label}
      </AlertDialog.Trigger>
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Undo the assistant change?</AlertDialog.Title>
          <AlertDialog.Description>Your changes since then will be lost.</AlertDialog.Description>
          <AlertDialog.Close />
        </AlertDialog.Header>
        <AlertDialog.Footer>
          <AlertDialog.Close>Cancel</AlertDialog.Close>
          <AlertDialog.Close render={<Button variant="danger" icon={Undo2Icon} />} onClick={() => onUndo(true)}>
            Undo
          </AlertDialog.Close>
        </AlertDialog.Footer>
      </AlertDialog.Popup>
    </AlertDialog>
  );
}

// The draft exists nowhere else, so discarding it asks first.
function DiscardMessage({ disabled, onDiscard }: { disabled: boolean; onDiscard: () => void }) {
  return (
    <AlertDialog>
      <AlertDialog.Trigger render={<Button variant="ghost" icon={Trash2Icon} />} disabled={disabled}>
        Discard
      </AlertDialog.Trigger>
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Discard the message?</AlertDialog.Title>
          <AlertDialog.Description>It cannot be restored.</AlertDialog.Description>
          <AlertDialog.Close />
        </AlertDialog.Header>
        <AlertDialog.Footer>
          <AlertDialog.Close>Cancel</AlertDialog.Close>
          <AlertDialog.Close render={<Button variant="danger" icon={Trash2Icon} />} onClick={onDiscard}>
            Discard
          </AlertDialog.Close>
        </AlertDialog.Footer>
      </AlertDialog.Popup>
    </AlertDialog>
  );
}
