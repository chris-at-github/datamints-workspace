import { CheckIcon, ClockIcon, XIcon } from "lucide-react";
import { Alert } from "@/components/Alert/Alert";
import { Collapsible } from "@/components/Collapsible/Collapsible";
import { DataTable, DataTableCell, DataTableHead, Result } from "@/components/DataTable/DataTable";
import { ListSection } from "@/components/ListSection/ListSection";
import { Time } from "@/components/Time/Time";
import type { ClaudeCall } from "@/lib/claude";
import { ticketCodeMessage, ticketErrorMessage } from "@/lib/ticket-errors";
import { useLoad } from "@/lib/use-load";
import styles from "./ClaudeActivity.module.css";

const TOOLS: Record<string, string> = {
  request_ticket_release: "Asked for the release",
  read_ticket: "Read the ticket",
  read_ticket_messages: "Read older messages",
  read_ticket_attachment: "Read an attachment",
  read_note: "Read a note",
  post_note: "Post a note",
  change_note: "Change a note",
  change_ticket: "Change the ticket",
  restore_ticket: "Restore previous texts",
  create_subtask: "Create a subtask",
  create_draft: "Create the draft",
  read_draft: "Read the draft",
  change_draft: "Change the draft",
  prepare_upload: "Prepare a file upload",
  read_customer_message: "Read the message draft",
  create_customer_message: "Create the message draft",
  change_customer_message: "Change the message draft",
};

// Other details are shown as they are, e.g. the number of a subtask.
const FIELDS: Record<string, string> = {
  title: "title",
  description: "description",
  internalDescription: "internal description",
  target: "team or project",
  text: "text",
  attachments: "attachments",
  stage: "stage",
};

const RESULTS: Record<string, string> = {
  ok: "Done",
  released: "Released",
  pending: "Request sent",
  rejected: "Rejected",
  ticket_not_released: "Not released",
  ticket_ambiguous: "Two tickets have this number",
  message_not_found: "No such message",
  attachment_not_found: "No such attachment",
  started: "Not finished",
  note_unclear: "Not confirmed by Odoo",
  other_note_unclear: "Another note is not confirmed",
  note_may_be_posting: "Still running",
  note_rejected: "Refused by Odoo",
  note_changed: "Changed in Odoo meanwhile",
  note_not_editable: "Not an own note",
  ticket_changed: "Changed in Odoo meanwhile",
  change_unclear: "Not confirmed by Odoo",
  change_rejected: "Refused by Odoo",
  formatting_loss: "Would lose formatting",
  passage_not_found: "Text not found",
  passage_ambiguous: "Text not unique",
  passages_overlap: "Texts overlap",
  change_incomplete: "Incomplete",
  text_not_empty: "Text not empty",
  text_empty: "Text empty",
  text_too_long: "Text too long",
  link_not_restorable: "Unknown image or file",
  creation_unclear: "Not confirmed by Odoo",
  draft_locked: "Still running",
  draft_outdated: "Changed meanwhile",
  upload_not_found: "File missing",
  files_differ: "Other files than before",
  ticket_rejected: "Refused by Odoo",
  parent_is_helpdesk: "Not a task",
  message_exists: "Another draft exists",
  message_outdated: "Changed meanwhile",
  message_locked: "Being sent or not confirmed",
  message_format: "Formatting not possible",
  attachment_internal: "File of an internal note",
  stage_unavailable: "Stage not possible",
  stage_differs: "Other stage than before",
};

const SUCCESSES = ["ok", "released"];
const UNFINISHED = ["pending", "started"];

function formatAction(tool: string, details: string[]) {
  const names = details.map((detail) => FIELDS[detail] ?? detail);

  return [TOOLS[tool] ?? tool, names.join(", ")].filter(Boolean).join(": ");
}

// What Claude did with a ticket or draft; nothing without a call.
export function ClaudeActivity({ load }: { load: () => Promise<ClaudeCall[]> }) {
  const { data: calls = [], error } = useLoad("claude-calls", load);

  if (error) {
    return <Alert variant="error">{ticketErrorMessage(error)}</Alert>;
  }

  if (calls.length === 0) {
    return null;
  }

  return (
    <ListSection aria-label="Claude activity">
      <Collapsible summary="Claude activity" count={calls.length}>
        <DataTable>
          <thead>
            <tr>
              <DataTableHead>Time</DataTableHead>
              <DataTableHead isWide>Action</DataTableHead>
              <DataTableHead>Result</DataTableHead>
            </tr>
          </thead>
          <tbody>
            {calls.map(({ id, tool, result, details, createdAt }) => (
              <tr key={id}>
                <DataTableCell label="Time" isNowrap>
                  <Time isoString={createdAt} format="day" />
                </DataTableCell>
                <DataTableCell label="Action">{formatAction(tool, details)}</DataTableCell>
                <DataTableCell label="Result" className={styles.result}>
                  <Result
                    icon={SUCCESSES.includes(result) ? CheckIcon : UNFINISHED.includes(result) ? ClockIcon : XIcon}
                    isFailed={!SUCCESSES.includes(result) && !UNFINISHED.includes(result)}
                  >
                    {RESULTS[result] ?? ticketCodeMessage(result)}
                  </Result>
                </DataTableCell>
              </tr>
            ))}
          </tbody>
        </DataTable>
      </Collapsible>
    </ListSection>
  );
}
