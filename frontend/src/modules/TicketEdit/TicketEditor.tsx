import { SaveIcon } from "lucide-react";
import { useId, useState } from "react";
import { useNavigate } from "react-router";
import { ActionBar, ActionBarNote } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { AlertDialog } from "@/components/AlertDialog";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { Composer } from "@/components/Composer/Composer";
import { DetailHeader } from "@/components/DetailHeader/DetailHeader";
import { Field } from "@/components/Field";
import { Panel } from "@/components/Panel/Panel";
import { Section } from "@/components/Section/Section";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { ticketTypeAbbreviation } from "@/components/TicketBadge/TicketBadge";
import { useToast } from "@/components/Toast/Toast";
import { MAX_TITLE_LENGTH } from "@/lib/ticket-drafts";
import { TEXT_FIELDS, TEXT_LABELS, type TicketTexts } from "@/lib/ticket-texts";
import { getTicketPath, type TicketDetails } from "@/lib/tickets";
import { MarkdownField } from "@/modules/MarkdownField/MarkdownField";
import { ConflictDialog } from "./ConflictDialog";
import { EditAssistant } from "./EditAssistant";
import { SaveDialog } from "./SaveDialog";
import { useTextChanges } from "./use-text-changes";

export type TicketEditorProps = {
  ticket: TicketDetails;
  texts: TicketTexts;
};

// Changes the texts of a ticket in Odoo, by hand or with the AI. Only "Save" writes them.
export function TicketEditor({ ticket, texts }: TicketEditorProps) {
  const navigate = useNavigate();
  const { showToast } = useToast();
  const [isRunning, setIsRunning] = useState(false);
  const noteId = useId();
  const path = getTicketPath(ticket);
  const changes = useTextChanges({
    ticket,
    texts,
    onSaved: () => {
      showToast({ title: "Saved in Odoo" });
      void navigate(path);
    },
  });
  const { base, edits, changedFields, blocker, edit } = changes;
  const tooLong = TEXT_FIELDS.filter((field) => base[field].text === null);
  const note = !edits.title.trim() ? "Title missing" : changedFields.length > 0 ? "Unsaved changes" : "";

  return (
    <>
      <DetailHeader
        back={<BackLink to={path}>Ticket</BackLink>}
        ticket={
          <Ticket
            type={ticket.type}
            size="large"
            title={ticket.title}
            titleAs="h1"
            titleLang="de"
            number={
              <TicketNumber
                number={ticket.number}
                href={ticket.odooUrl}
                label={`Open ${ticketTypeAbbreviation(ticket.type)} ${ticket.number} in Odoo (new tab)`}
              />
            }
            project={ticket.group}
          />
        }
      >
        {tooLong.length > 0 && (
          <Alert variant="warning">
            Too long to be edited here: {tooLong.map((field) => TEXT_LABELS[field]).join(", ")}.{" "}
            <a href={ticket.odooUrl} target="_blank" rel="noopener noreferrer">
              Edit in Odoo
            </a>
          </Alert>
        )}
      </DetailHeader>
      <Section aria-label="Texts">
        <Panel>
          <Composer>
            <Field>
              <Field.Label>{TEXT_LABELS.title}</Field.Label>
              <Field.Control
                lang="de"
                autoComplete="off"
                maxLength={MAX_TITLE_LENGTH}
                readOnly={isRunning || base.title.text === null}
                value={edits.title}
                onValueChange={(value) => edit("title", value)}
              />
            </Field>
            {base.description.text !== null && (
              <MarkdownField
                label={TEXT_LABELS.description}
                hint="Markdown. Visible to the customer."
                value={edits.description}
                isReadOnly={isRunning}
                onChange={(value) => edit("description", value)}
              />
            )}
            {base.internalDescription.text !== null && (
              <MarkdownField
                label={TEXT_LABELS.internalDescription}
                isCompact
                value={edits.internalDescription}
                isReadOnly={isRunning}
                onChange={(value) => edit("internalDescription", value)}
              />
            )}
          </Composer>
          <ActionBar>
            <Button
              variant="primary"
              icon={SaveIcon}
              disabled={isRunning || changedFields.length === 0 || !edits.title.trim()}
              aria-describedby={noteId}
              onClick={changes.confirm}
            >
              Save …
            </Button>
            <Button.Link to={path}>Cancel</Button.Link>
            <ActionBarNote id={noteId}>{note}</ActionBarNote>
          </ActionBar>
        </Panel>
      </Section>
      {/* The AI needs all texts, it would return a missing one as empty. */}
      {tooLong.length === 0 && (
        <EditAssistant
          ticket={ticket}
          edits={edits}
          onReplace={changes.replaceEdits}
          isRunning={isRunning}
          onRunningChange={setIsRunning}
        />
      )}
      <SaveDialog changes={changes} />
      <ConflictDialog changes={changes} />
      <AlertDialog open={blocker.state === "blocked"} onOpenChange={(isOpen) => !isOpen && blocker.reset?.()}>
        <AlertDialog.Popup>
          <AlertDialog.Header>
            <AlertDialog.Title>Discard your changes?</AlertDialog.Title>
            <AlertDialog.Description>They are not saved in Odoo.</AlertDialog.Description>
            <AlertDialog.Close />
          </AlertDialog.Header>
          <AlertDialog.Footer>
            <AlertDialog.Close>Cancel</AlertDialog.Close>
            <Button variant="danger" onClick={() => blocker.proceed?.()}>
              Discard
            </Button>
          </AlertDialog.Footer>
        </AlertDialog.Popup>
      </AlertDialog>
    </>
  );
}
