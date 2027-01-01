import { MailIcon, NotebookPenIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Section } from "@/components/Section/Section";
import { type CustomerMessage, loadCustomerMessage } from "@/lib/customer-messages";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { loadUnpostedNotes, type UnpostedNote } from "@/lib/ticket-notes";
import type { StageProblem } from "@/lib/ticket-stages";
import type { TicketConversation as Conversation, TicketDetails, TicketMessage } from "@/lib/tickets";
import { type LoadState, useLoad } from "@/lib/use-load";
import { useNotifications } from "@/lib/use-notifications";
import { MessageDraft } from "@/modules/CustomerMessage/MessageDraft";
import { NewMessageDialog } from "@/modules/CustomerMessage/NewMessageDialog";
import { AiHint } from "@/modules/TicketInput/AiHint";
import { EditNoteDialog } from "@/modules/TicketNote/EditNoteDialog";
import { NewNoteDialog } from "@/modules/TicketNote/NewNoteDialog";
import { UnpostedNotes } from "@/modules/TicketNote/UnpostedNotes";
import { StageProblemNotice } from "@/modules/TicketStage/StageProblemNotice";
import { TicketConversation } from "./TicketConversation";
import styles from "./TicketDetail.module.css";

// The open dialog; a note is null if it is a new one.
type OpenDialog =
  | { kind: "note"; note: UnpostedNote | null }
  | { kind: "edit-note"; message: TicketMessage }
  | { kind: "new-message" };

export type TicketCommunicationProps = {
  ticket: TicketDetails;
  conversation: LoadState<Conversation>;
  // An active ticket of the own list.
  canChange: boolean;
  // The stage of the ticket may be another one.
  onChange: () => void;
};

// The conversation with messages to the customer and own notes.
export function TicketCommunication({ ticket, conversation, canChange, onChange }: TicketCommunicationProps) {
  const newNoteRef = useRef<HTMLButtonElement>(null);
  const newMessageRef = useRef<HTMLButtonElement>(null);
  const draftRef = useRef<HTMLElement>(null);
  const loadedMessage = useLoad("customer-message", () => loadCustomerMessage(ticket));
  // What happened to the draft since it was loaded.
  const [changedMessage, setChangedMessage] = useState<{ message: CustomerMessage | null } | null>(null);
  const message = changedMessage ? changedMessage.message : loadedMessage.data;
  const [stageProblem, setStageProblem] = useState<StageProblem | null>(null);
  const unposted = useLoad("notes", () => loadUnpostedNotes(ticket));
  const [dialog, setDialog] = useState<OpenDialog | null>(null);
  const [hint, setHint] = useState("");

  const { newMessages } = useNotifications();
  const arrivedCount = newMessages.filter((arrived) => arrived.ticket.type === ticket.type && arrived.ticket.id === ticket.id).length;
  const shownCountRef = useRef(arrivedCount);
  // A shown draft may have typed changes, and the text in the dialog must stay.
  const canShowArrived = message === null && dialog?.kind !== "new-message";

  // Shows a draft the assistant creates while the page is open.
  useEffect(() => {
    if (arrivedCount === shownCountRef.current || !canShowArrived) {
      return;
    }

    let isOutdated = false;
    loadCustomerMessage({ type: ticket.type, id: ticket.id }).then(
      (arrived) => {
        if (!isOutdated) {
          shownCountRef.current = arrivedCount;
          setChangedMessage({ message: arrived });
        }
      },
      // The next reload of the page shows it.
      () => undefined,
    );

    return () => {
      isOutdated = true;
    };
  }, [arrivedCount, canShowArrived, ticket.type, ticket.id]);

  const isConversationTooLong = conversation.data?.isTooLongForAi ?? false;

  // Gets null if nothing reached Odoo.
  function handleClose(feedback: string | null, problem: StageProblem | null = null) {
    setDialog(null);
    // Also after an error, the note is stored then.
    unposted.reload();

    if (feedback !== null) {
      setHint(feedback);
      setStageProblem(problem);
      conversation.reload();
      onChange();
    }
  }

  function handleMessageChange(changed: CustomerMessage | null) {
    // "New message" has to be there for the focus.
    flushSync(() => setChangedMessage({ message: changed }));

    if (changed === null) {
      newMessageRef.current?.focus();
    }
  }

  function handleSent(problem: StageProblem | null) {
    // It was about the draft.
    setHint("");
    setStageProblem(problem);
    handleMessageChange(null);
    conversation.reload();
    onChange();
  }

  return (
    <>
      {unposted.error ? (
        <Section aria-label="Notes not posted">
          <Alert variant="error">{ticketErrorMessage(unposted.error)}</Alert>
        </Section>
      ) : null}
      <UnpostedNotes
        notes={unposted.data ?? []}
        canOpen={canChange}
        onOpen={(note) => setDialog({ kind: "note", note })}
        onDiscarded={unposted.reload}
      />
      {loadedMessage.error ? (
        <Section aria-label="Message draft">
          <Alert variant="error">{ticketErrorMessage(loadedMessage.error)}</Alert>
        </Section>
      ) : null}
      {stageProblem && (
        <StageProblemNotice
          problem={stageProblem}
          odooUrl={ticket.odooUrl}
          onClose={() => {
            setStageProblem(null);
            newNoteRef.current?.focus();
          }}
        />
      )}
      <AiHint
        text={hint}
        onClose={() => {
          setHint("");
          newNoteRef.current?.focus();
        }}
      />
      {message && (
        <MessageDraft
          key={message.id}
          ref={draftRef}
          ticket={ticket}
          message={message}
          conversation={conversation.data}
          canChange={canChange}
          finalFocusRef={newMessageRef}
          onChange={handleMessageChange}
          onSent={handleSent}
          onReload={conversation.reload}
        />
      )}
      <TicketConversation
        data={conversation.data}
        error={conversation.error}
        action={
          canChange && (
            <div className={styles.conversation__actions}>
              {message === null && (
                <Button ref={newMessageRef} icon={MailIcon} onClick={() => setDialog({ kind: "new-message" })}>
                  New message
                </Button>
              )}
              <Button ref={newNoteRef} icon={NotebookPenIcon} onClick={() => setDialog({ kind: "note", note: null })}>
                New note
              </Button>
            </div>
          )
        }
        onEdit={canChange ? (edited) => setDialog({ kind: "edit-note", message: edited }) : undefined}
      />
      {dialog?.kind === "note" && (
        <NewNoteDialog
          ticket={ticket}
          note={dialog.note}
          isConversationTooLong={isConversationTooLong}
          finalFocusRef={newNoteRef}
          onClose={handleClose}
        />
      )}
      {dialog?.kind === "edit-note" && (
        <EditNoteDialog
          ticket={ticket}
          message={dialog.message}
          isConversationTooLong={isConversationTooLong}
          onClose={handleClose}
        />
      )}
      {dialog?.kind === "new-message" && (
        <NewMessageDialog
          ticket={ticket}
          isConversationTooLong={isConversationTooLong}
          finalFocusRef={draftRef}
          onCreated={(created, feedback) => {
            // The draft has to be there for the focus when the dialog closes.
            flushSync(() => setChangedMessage({ message: created }));
            setHint(feedback);
            setDialog(null);
          }}
          onClose={() => setDialog(null)}
        />
      )}
    </>
  );
}
