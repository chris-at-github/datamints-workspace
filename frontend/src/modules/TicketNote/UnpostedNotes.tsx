import { PencilIcon, Trash2Icon } from "lucide-react";
import { useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { Tag } from "@/components/Tag/Tag";
import { Time } from "@/components/Time/Time";
import { formatDayDateTime } from "@/lib/date";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { discardNote, type UnpostedNote, type UnpostedNoteState } from "@/lib/ticket-notes";
import styles from "./TicketNote.module.css";

const STATES: Record<UnpostedNoteState, string> = { waiting: "Not posted", posting: "Posting", unclear: "Not confirmed" };

export type UnpostedNotesProps = {
  notes: UnpostedNote[];
  // Not in the archive.
  canOpen: boolean;
  onOpen: (note: UnpostedNote) => void;
  onDiscarded: () => void;
};

// Own notes that Odoo did not take or confirm. Shows nothing without any.
export function UnpostedNotes({ notes, canOpen, onOpen, onDiscarded }: UnpostedNotesProps) {
  const [error, setError] = useState<unknown>(null);
  const [isPending, setIsPending] = useState(false);

  async function discard(note: UnpostedNote) {
    setIsPending(true);
    setError(null);

    try {
      await discardNote(note.id);
    } catch (reason) {
      setError(reason);
    }

    // Also after an error, the note may have another state now.
    onDiscarded();
    setIsPending(false);
  }

  if (notes.length === 0) {
    return null;
  }

  return (
    <ListSection heading="Notes not posted" count={notes.length} isCountPrimary>
      <ListSectionPanel>
        {error !== null && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
        <CardList>
          {notes.map((note) => {
            const time = formatDayDateTime(note.createdAt);

            return (
              <CardListItem key={note.id}>
                <ListRow
                  main={
                    <div className={styles.note}>
                      <p className={styles.note__text} lang="de">
                        {note.text}
                      </p>
                      <div className={styles.note__meta}>
                        <Time isoString={note.createdAt} format="day" />
                        <Tag>{STATES[note.state]}</Tag>
                        {note.byAssistant && <Tag>Claude</Tag>}
                        {note.files.length > 0 && <span>{note.files.map(({ name }) => name).join(", ")}</span>}
                      </div>
                    </div>
                  }
                  actions={
                    <>
                      {canOpen && (
                        <Button size="small" icon={PencilIcon} aria-label={`Open note, ${time}`} onClick={() => onOpen(note)}>
                          Open
                        </Button>
                      )}
                      {note.state === "waiting" && (
                        <DiscardNote label={`Discard note, ${time}`} disabled={isPending} onDiscard={() => void discard(note)} />
                      )}
                    </>
                  }
                />
              </CardListItem>
            );
          })}
        </CardList>
      </ListSectionPanel>
    </ListSection>
  );
}

// The note exists nowhere else, so discarding it asks first.
function DiscardNote({ label, disabled, onDiscard }: { label: string; disabled: boolean; onDiscard: () => void }) {
  return (
    <AlertDialog>
      <AlertDialog.Trigger
        render={<Button.Icon size="small" variant="ghost" icon={Trash2Icon} data-tooltip="Discard" data-tooltip-align="end" aria-label={label} />}
        disabled={disabled}
      />
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Discard the note?</AlertDialog.Title>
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
