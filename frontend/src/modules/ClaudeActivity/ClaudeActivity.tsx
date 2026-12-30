import { CheckIcon, ClockIcon, XIcon } from "lucide-react";
import { Alert } from "@/components/Alert/Alert";
import { Collapsible } from "@/components/Collapsible/Collapsible";
import { DataTable, DataTableCell, DataTableHead, Result } from "@/components/DataTable/DataTable";
import { ListSection } from "@/components/ListSection/ListSection";
import { Time } from "@/components/Time/Time";
import { loadClaudeCalls } from "@/lib/claude";
import { ticketCodeMessage, ticketErrorMessage } from "@/lib/ticket-errors";
import type { TicketKey } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";

const TOOLS: Record<string, string> = {
  request_ticket_release: "Asked for the release",
  read_ticket: "Read the ticket",
  read_ticket_messages: "Read older messages",
  read_ticket_attachment: "Read an attachment",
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
};

const SUCCESSES = ["ok", "released"];

// What Claude did with the ticket; nothing without a call.
export function ClaudeActivity({ ticket }: { ticket: TicketKey }) {
  const { data: calls = [], error } = useLoad("claude-calls", () => loadClaudeCalls(ticket));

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
            {calls.map(({ id, tool, result, createdAt }) => (
              <tr key={id}>
                <DataTableCell label="Time" isNowrap>
                  <Time isoString={createdAt} format="day" />
                </DataTableCell>
                <DataTableCell label="Action">{TOOLS[tool] ?? tool}</DataTableCell>
                <DataTableCell label="Result">
                  <Result
                    icon={SUCCESSES.includes(result) ? CheckIcon : result === "pending" ? ClockIcon : XIcon}
                    isFailed={!SUCCESSES.includes(result) && result !== "pending"}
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
