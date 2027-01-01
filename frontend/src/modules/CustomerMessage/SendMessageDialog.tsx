import { ExternalLinkIcon, RefreshCwIcon, SendIcon } from "lucide-react";
import { type RefObject, useRef, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { EmailPreview } from "@/components/EmailPreview/EmailPreview";
import { Field } from "@/components/Field";
import { FileList, FileListItem } from "@/components/FileList/FileList";
import { Loading } from "@/components/Loading/Loading";
import { Tag } from "@/components/Tag/Tag";
import { ApiError } from "@/lib/api";
import { loadSending, type MessageSending, sendMessage } from "@/lib/customer-messages";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { applyStageDecision, type StageDecision, type StageProblem } from "@/lib/ticket-stages";
import { useLoad } from "@/lib/use-load";
import { StageChoice } from "@/modules/TicketStage/StageChoice";
import { LargeAttachments } from "./MessageAttachments";
import { MessageRecipients } from "./MessageRecipients";

// The state the user saw is outdated, so the new one is shown.
const CHANGED_CODES = ["message_changed", "stage_unavailable", "message_without_recipients"];
// The draft itself has another state now, the page shows it.
const LEFT_CODES = ["message_unclear", "message_may_be_posting", "message_locked", "message_not_found"];

export type SendMessageDialogProps = {
  // Of the message.
  id: number;
  odooUrl: string;
  // Made here or on the draft.
  stageDecision: StageDecision | null;
  onDecideStage: (decision: StageDecision) => void;
  // Gets the focus back if nothing was sent. It was disabled while the draft was saved.
  openerRef: RefObject<HTMLElement | null>;
  // Gets the focus after sending, the button that opened the dialog is gone then.
  finalFocusRef: RefObject<HTMLElement | null>;
  onSent: (stageProblem: StageProblem | null) => void;
  // Nothing was sent, or it is not known. The dialog is mounted as long as it is open.
  onClose: (error: unknown) => void;
};

// The only way to the customer: shows everything that goes out, and sends exactly that.
export function SendMessageDialog({ id, odooUrl, stageDecision, onDecideStage, openerRef, finalFocusRef, onSent, onClose }: SendMessageDialogProps) {
  const { data: sending, error: loadError, reload } = useLoad("sending", () => loadSending(id));
  const [isSending, setIsSending] = useState(false);
  // Outdated until the reloaded state is there.
  const [outdatedState, setOutdatedState] = useState<string | null>(null);
  const [error, setError] = useState<unknown>(null);
  const isSentRef = useRef(false);
  const stage = sending && applyStageDecision(sending.stage, stageDecision);
  const files = [
    ...(sending?.attachments ?? []).map((file) => ({ ...file, key: `attachment-${file.id}` })),
    ...(sending?.files ?? []).map((file) => ({ ...file, key: `file-${file.id}`, internal: false })),
  ];

  async function send({ state }: MessageSending) {
    setIsSending(true);
    setError(null);

    try {
      const { stageProblem } = await sendMessage(id, { state, stage: stage?.chosen ?? null });
      isSentRef.current = true;
      onSent(stageProblem);

      return;
    } catch (reason) {
      const code = reason instanceof ApiError ? (reason.code ?? "") : "";

      if (LEFT_CODES.includes(code)) {
        onClose(reason);

        return;
      }

      if (CHANGED_CODES.includes(code)) {
        setOutdatedState(state);
        reload();
      }

      setError(reason);
    }

    setIsSending(false);
  }

  const toolbar = (
    <Dialog.Toolbar>
      <Button.Link size="small" variant="ghost" icon={ExternalLinkIcon} to={odooUrl} target="_blank" rel="noopener noreferrer">
        Open in Odoo
      </Button.Link>
      <Button
        size="small"
        variant="ghost"
        icon={RefreshCwIcon}
        disabled={isSending}
        onClick={() => {
          setError(null);
          reload();
        }}
      >
        Reload
      </Button>
    </Dialog.Toolbar>
  );

  return (
    <Dialog open onOpenChange={(isOpen) => !isOpen && !isSending && onClose(null)}>
      <Dialog.Popup finalFocus={() => (isSentRef.current ? finalFocusRef : openerRef).current ?? true}>
        <Dialog.Header>
          <Dialog.Title>Send the message to the customer?</Dialog.Title>
          <Dialog.Close disabled={isSending} />
        </Dialog.Header>
        <Dialog.Body isSingle={!sending}>
          {loadError ? (
            <>
              {toolbar}
              <Alert variant="error">{ticketErrorMessage(loadError)}</Alert>
            </>
          ) : null}
          {!sending && !loadError && <Loading>Loading recipients, attachments and stages …</Loading>}
          {sending && (
            <>
              <Dialog.Main>
                <Field>
                  <Field.Label nativeLabel={false} render={<span />}>
                    Message
                  </Field.Label>
                  <EmailPreview isCompact aria-label="Preview of the message" html={sending.html} />
                </Field>
              </Dialog.Main>
              <Dialog.Aside>
                {toolbar}
                <MessageRecipients recipients={sending.recipients} error={null} />
                {files.length > 0 && (
                  <Field.Set legend="Attachments">
                    <FileList aria-label="Attachments">
                      {files.map(({ key, name, size, internal }) => (
                        <FileListItem key={key} name={name} size={size} status={internal && <Tag>Internal note</Tag>} />
                      ))}
                    </FileList>
                    <LargeAttachments sizes={files.map(({ size }) => size)} />
                  </Field.Set>
                )}
              </Dialog.Aside>
              {stage && stage.selection.options.length > 0 && (
                <Dialog.Wide>
                  <StageChoice
                    label="Stage after sending"
                    value={stage}
                    disabled={isSending}
                    onChange={(chosen) => onDecideStage({ chosen })}
                  />
                </Dialog.Wide>
              )}
            </>
          )}
        </Dialog.Body>
        {error !== null && (
          <Dialog.Error>
            <Alert variant="error">{ticketErrorMessage(error)}</Alert>
          </Dialog.Error>
        )}
        <Dialog.Footer>
          <Button
            variant="primary"
            icon={SendIcon}
            isLoading={isSending}
            disabled={!sending || sending.recipients.length === 0 || sending.state === outdatedState}
            onClick={() => sending && void send(sending)}
          >
            Send
          </Button>
        </Dialog.Footer>
      </Dialog.Popup>
    </Dialog>
  );
}
