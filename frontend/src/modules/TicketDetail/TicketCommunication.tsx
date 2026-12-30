import { NotebookPenIcon } from "lucide-react";
import { useRef, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { Section } from "@/components/Section/Section";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { loadUnpostedNotes, type UnpostedNote } from "@/lib/ticket-notes";
import type { TicketConversation as Conversation, TicketKey, TicketMessage } from "@/lib/tickets";
import { type LoadState, useLoad } from "@/lib/use-load";
import { AiHint } from "@/modules/TicketInput/AiHint";
import { EditNoteDialog } from "@/modules/TicketNote/EditNoteDialog";
import { NewNoteDialog } from "@/modules/TicketNote/NewNoteDialog";
import { UnpostedNotes } from "@/modules/TicketNote/UnpostedNotes";
import { TicketConversation } from "./TicketConversation";

// The open dialog; a note is null if it is a new one.
type OpenDialog = { kind: "note"; note: UnpostedNote | null } | { kind: "message"; message: TicketMessage };

export type TicketCommunicationProps = {
  ticket: TicketKey;
  conversation: LoadState<Conversation>;
  // An active ticket of the own list.
  canChange: boolean;
};

// The conversation with writing and changing own notes.
export function TicketCommunication({ ticket, conversation, canChange }: TicketCommunicationProps) {
  const newNoteRef = useRef<HTMLButtonElement>(null);
  const unposted = useLoad("notes", () => loadUnpostedNotes(ticket));
  const [dialog, setDialog] = useState<OpenDialog | null>(null);
  const [hint, setHint] = useState("");

  const isConversationTooLong = conversation.data?.isTooLongForAi ?? false;

  // Gets null if nothing reached Odoo.
  function handleClose(feedback: string | null) {
    setDialog(null);
    // Also after an error, the note is stored then.
    unposted.reload();

    if (feedback !== null) {
      setHint(feedback);
      conversation.reload();
    }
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
      <AiHint
        text={hint}
        onClose={() => {
          setHint("");
          newNoteRef.current?.focus();
        }}
      />
      <TicketConversation
        data={conversation.data}
        error={conversation.error}
        action={
          canChange && (
            <Button ref={newNoteRef} icon={NotebookPenIcon} onClick={() => setDialog({ kind: "note", note: null })}>
              New note
            </Button>
          )
        }
        onEdit={canChange ? (message) => setDialog({ kind: "message", message }) : undefined}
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
      {dialog?.kind === "message" && (
        <EditNoteDialog
          ticket={ticket}
          message={dialog.message}
          isConversationTooLong={isConversationTooLong}
          onClose={handleClose}
        />
      )}
    </>
  );
}
