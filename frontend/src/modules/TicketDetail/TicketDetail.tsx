import { ArchiveIcon, ArchiveRestoreIcon, PencilIcon, PlusIcon, Trash2Icon } from "lucide-react";
import { useRef, useState } from "react";
import { Link, useNavigate, useRevalidator } from "react-router";
import { Alert } from "@/components/Alert/Alert";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { DetailHeader } from "@/components/DetailHeader/DetailHeader";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { MetaList, MetaListItem } from "@/components/MetaList/MetaList";
import { Section } from "@/components/Section/Section";
import { Tag } from "@/components/Tag/Tag";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { ticketTypeAbbreviation } from "@/components/TicketBadge/TicketBadge";
import { useToast } from "@/components/Toast/Toast";
import { loadClaudeCalls } from "@/lib/claude";
import { createDraft, getDraftPath } from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { loadRevisions } from "@/lib/ticket-texts";
import { getTicketPath, loadConversation, type RelatedTicket, type TicketDetails } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import { useTicketActions } from "@/lib/use-ticket-actions";
import { ClaudeActivity } from "@/modules/ClaudeActivity/ClaudeActivity";
import { RawText } from "@/modules/TicketDraft/RawText";
import { EditTicketDialog } from "@/modules/TicketEdit/EditTicketDialog";
import { AiHint } from "@/modules/TicketInput/AiHint";
import { RecentChanges } from "./RecentChanges";
import { TicketAttachments } from "./TicketAttachments";
import { TicketCommunication } from "./TicketCommunication";
import { TicketDescription } from "./TicketDescription";
import styles from "./TicketDetail.module.css";

// Only project tasks have a parent and subtasks.
const getTaskPath = ({ id }: RelatedTicket) => getTicketPath({ type: "project", id });

// A ticket as Odoo has it, also one that is not in the own list.
export function TicketDetail({ ticket }: { ticket: TicketDetails }) {
  const { isPending, add, setReleased, archive, restore, remove } = useTicketActions();
  const navigate = useNavigate();
  const { revalidate } = useRevalidator();
  const { showToast } = useToast();
  const conversation = useLoad("conversation", () => loadConversation(ticket));
  const [isCreating, setIsCreating] = useState(false);
  const [error, setError] = useState<unknown>(null);
  // Opened descriptions close after a change, they would show the old texts.
  const [changes, setChanges] = useState(0);
  const [isEditing, setIsEditing] = useState(false);
  // The choice for "Add", afterwards the ticket itself knows.
  const [isReleasing, setIsReleasing] = useState(true);
  const [hint, setHint] = useState("");
  const editRef = useRef<HTMLButtonElement>(null);
  const canChange = ticket.added && !ticket.archived;
  const revisions = useLoad(canChange ? "revisions" : null, () => loadRevisions(ticket));
  const name = `${ticketTypeAbbreviation(ticket.type)} ${ticket.number}`;

  function handleChange() {
    setChanges((count) => count + 1);
    revisions.reload();
    void revalidate();
  }

  // A subtask starts as a draft.
  async function createSubtask() {
    setIsCreating(true);
    setError(null);

    try {
      await navigate(getDraftPath((await createDraft({ parentId: ticket.id })).id));
    } catch (reason) {
      setError(reason);
    }

    setIsCreating(false);
  }

  return (
    <>
      <DetailHeader
        back={<BackLink to={ticket.archived ? "/tickets/archive" : "/tickets"}>{ticket.archived ? "Archive" : "Tickets"}</BackLink>}
        ticket={
          <Ticket
            type={ticket.type}
            size="large"
            title={ticket.title}
            titleAs="h1"
            titleLang="de"
            number={<TicketNumber number={ticket.number} href={ticket.odooUrl} label={`Open ${name} in Odoo (new tab)`} />}
            project={ticket.group}
          />
        }
        actions={
          <>
            {!ticket.added && (
              <Button variant="primary" icon={PlusIcon} disabled={isPending} onClick={() => void add(ticket, isReleasing)}>
                Add
              </Button>
            )}
            {!ticket.added && (
              <CheckboxField className={styles.release} checked={isReleasing} disabled={isPending} onCheckedChange={setIsReleasing}>
                Release for Claude
              </CheckboxField>
            )}
            {canChange && (
              <Button ref={editRef} icon={PencilIcon} onClick={() => setIsEditing(true)}>
                Edit …
              </Button>
            )}
            {ticket.type === "project" && canChange && !ticket.parent && (
              <Button icon={PlusIcon} isLoading={isCreating} onClick={() => void createSubtask()}>
                New subtask
              </Button>
            )}
            {canChange && (
              <Button icon={ArchiveIcon} disabled={isPending} onClick={() => void archive(ticket)}>
                Archive
              </Button>
            )}
            {ticket.archived && (
              <Button icon={ArchiveRestoreIcon} disabled={isPending} onClick={() => void restore(ticket)}>
                Restore
              </Button>
            )}
            {ticket.added && (
              <Button
                variant="ghost"
                icon={Trash2Icon}
                disabled={isPending}
                onClick={() => void remove(ticket, ticket.archived)}
              >
                Remove
              </Button>
            )}
          </>
        }
      >
        {error !== null && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
      </DetailHeader>
      <AiHint
        text={hint}
        onClose={() => {
          setHint("");
          editRef.current?.focus();
        }}
      />
      <MetaList>
        <MetaListItem term="Stage">{ticket.stage || "None"}</MetaListItem>
        {canChange && (
          <MetaListItem term="Claude">
            {/* Not disabled while it is saved, that would lose the focus. */}
            <CheckboxField
              checked={ticket.released}
              onCheckedChange={(released) => !isPending && void setReleased(ticket, released)}
            >
              Release for Claude
            </CheckboxField>
          </MetaListItem>
        )}
        {ticket.parent && (
          <MetaListItem term="Parent task">
            <Link to={getTaskPath(ticket.parent)} lang="de">
              {ticket.parent.number} {ticket.parent.title}
            </Link>
          </MetaListItem>
        )}
      </MetaList>
      <Section key={changes} aria-label="Descriptions">
        <TicketDescription ticket={ticket} field="public" heading="Description" />
        <TicketDescription ticket={ticket} field="internal" heading="Internal description" />
        {ticket.rawText && <RawText>{ticket.rawText}</RawText>}
      </Section>
      {canChange && (
        <RecentChanges
          ticket={ticket}
          revisions={revisions}
          onRestore={() => {
            showToast({ title: "Restored" });
            handleChange();
          }}
        />
      )}
      {ticket.subtasks.length > 0 && (
        <ListSection heading="Subtasks" count={ticket.subtasks.length}>
          <ListSectionPanel>
            <CardList>
              {ticket.subtasks.map((subtask) => (
                <CardListItem key={subtask.id}>
                  <ListRow
                    main={
                      <Ticket
                        size="default"
                        title={subtask.title}
                        titleLang="de"
                        to={getTaskPath(subtask)}
                        number={<TicketNumber number={subtask.number} />}
                        meta={subtask.stage ? [<Tag key="stage">{subtask.stage}</Tag>] : []}
                      />
                    }
                  />
                </CardListItem>
              ))}
            </CardList>
          </ListSectionPanel>
        </ListSection>
      )}
      <TicketAttachments
        ticket={ticket}
        attachments={conversation.data?.attachments ?? []}
        canAdd={canChange}
        onTransfer={conversation.reload}
      />
      <TicketCommunication ticket={ticket} conversation={conversation} canChange={canChange} onChange={() => void revalidate()} />
      <ClaudeActivity load={() => loadClaudeCalls(ticket)} />
      {isEditing && (
        <EditTicketDialog
          ticket={ticket}
          isConversationTooLong={conversation.data?.isTooLongForAi ?? false}
          onChange={handleChange}
          onClose={(feedback) => {
            setIsEditing(false);
            setHint(feedback ?? hint);
          }}
        />
      )}
    </>
  );
}
