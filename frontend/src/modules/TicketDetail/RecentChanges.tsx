import { Undo2Icon } from "lucide-react";
import { useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { Dialog } from "@/components/Dialog";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { Loading } from "@/components/Loading/Loading";
import { Time } from "@/components/Time/Time";
import { ApiError } from "@/lib/api";
import { formatDayDateTime } from "@/lib/date";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import {
  loadRevisions,
  loadTicketTexts,
  restoreRevision,
  TEXT_LABELS,
  type TicketRevision,
  type TicketTexts,
} from "@/lib/ticket-texts";
import type { TicketKey } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import { TextChange } from "@/modules/TicketEdit/TextChange";
import styles from "./TicketDetail.module.css";

export type RecentChangesProps = {
  ticket: TicketKey;
  // Odoo has other texts now.
  onRestore: () => void;
};

// Own changes of the last day, which can be taken back.
export function RecentChanges({ ticket, onRestore }: RecentChangesProps) {
  const { data: revisions = [], error, reload } = useLoad("revisions", () => loadRevisions(ticket));
  const [selected, setSelected] = useState<TicketRevision | null>(null);

  if (error) {
    return <Alert variant="error">{ticketErrorMessage(error)}</Alert>;
  }

  if (revisions.length === 0) {
    return null;
  }

  return (
    <ListSection heading="Recent changes" count={revisions.length}>
      <ListSectionPanel>
        <CardList>
          {revisions.map((revision) => {
            const fields = revision.texts.map(({ field }) => TEXT_LABELS[field]).join(", ");

            return (
              <CardListItem key={revision.id}>
                <ListRow
                  main={
                    <p className={styles.change}>
                      {fields} <Time isoString={revision.createdAt} format="day" />
                    </p>
                  }
                  actions={
                    <Button
                      size="small"
                      icon={Undo2Icon}
                      aria-label={`Restore ${fields}, ${formatDayDateTime(revision.createdAt)} …`}
                      onClick={() => setSelected(revision)}
                    >
                      Restore …
                    </Button>
                  }
                />
              </CardListItem>
            );
          })}
        </CardList>
      </ListSectionPanel>
      <Dialog open={selected !== null} onOpenChange={(isOpen) => !isOpen && setSelected(null)}>
        <Dialog.Popup>
          {selected && (
            <Restoration
              ticket={ticket}
              revision={selected}
              onDone={() => {
                setSelected(null);
                reload();
                onRestore();
              }}
            />
          )}
        </Dialog.Popup>
      </Dialog>
    </ListSection>
  );
}

type RestorationProps = {
  ticket: TicketKey;
  revision: TicketRevision;
  onDone: () => void;
};

// Compares the texts in Odoo with the ones from before the change.
function Restoration({ ticket, revision, onDone }: RestorationProps) {
  const { data: current, error: loadError, reload } = useLoad("texts", () => loadTicketTexts(ticket));
  const [isRestoring, setIsRestoring] = useState(false);
  const [error, setError] = useState<unknown>(null);

  async function restore(shown: TicketTexts) {
    setIsRestoring(true);
    setError(null);

    try {
      await restoreRevision(ticket, revision.id, Object.fromEntries(revision.texts.map(({ field }) => [field, shown[field].hash])));
      onDone();
    } catch (reason) {
      setError(reason);

      // Shows the newer version before it can be replaced.
      if (reason instanceof ApiError && reason.code === "ticket_changed") {
        reload();
      }

      setIsRestoring(false);
    }
  }

  const isChangedSince =
    current !== undefined && revision.texts.some(({ field, writtenHash }) => writtenHash !== null && writtenHash !== current[field].hash);
  const shownError = error ?? loadError;

  return (
    <>
      <Dialog.Header>
        <Dialog.Title>Restore the previous texts?</Dialog.Title>
        <Dialog.Close />
      </Dialog.Header>
      <Dialog.Body isSingle>
        {!current && !loadError && <Loading>Loading …</Loading>}
        {isChangedSince && <Alert variant="warning">Changed in Odoo since your change. Restoring overwrites that, too.</Alert>}
        {current &&
          revision.texts.map(({ field, text }) => <TextChange key={field} field={field} before={current[field].text} after={text} />)}
      </Dialog.Body>
      {Boolean(shownError) && (
        <Dialog.Error>
          <Alert variant="error">{ticketErrorMessage(shownError)}</Alert>
        </Dialog.Error>
      )}
      <Dialog.Footer>
        <Button
          variant="primary"
          icon={Undo2Icon}
          isLoading={isRestoring}
          disabled={!current}
          onClick={() => current && void restore(current)}
        >
          Restore
        </Button>
      </Dialog.Footer>
    </>
  );
}
