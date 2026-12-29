import { Alert } from "@/components/Alert/Alert";
import { DataTable, DataTableCell, DataTableHead } from "@/components/DataTable/DataTable";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Loading } from "@/components/Loading/Loading";
import { Panel } from "@/components/Panel/Panel";
import { RichText } from "@/components/RichText/RichText";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Tag } from "@/components/Tag/Tag";
import { Time } from "@/components/Time/Time";
import { formatFileSize } from "@/lib/file-size";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { loadConversation, type TicketKey, type TicketMessage } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import styles from "./TicketDetail.module.css";

// Attachments and messages, loaded after the head of the page.
export function TicketConversation({ ticket }: { ticket: TicketKey }) {
  const { data, error } = useLoad("conversation", () => loadConversation(ticket));

  if (error) {
    return (
      <Section aria-label="Conversation">
        <Alert variant="error">{ticketErrorMessage(error)}</Alert>
      </Section>
    );
  }

  if (!data) {
    return (
      <Section aria-label="Conversation">
        <Loading>Loading conversation …</Loading>
      </Section>
    );
  }

  return (
    <>
      {data.attachments.length > 0 && (
        <Section aria-labelledby="attachments-heading">
          <SectionHeading id="attachments-heading">Attachments</SectionHeading>
          <DataTable>
            <thead>
              <tr>
                <DataTableHead isWide>Name</DataTableHead>
                <DataTableHead>Type</DataTableHead>
                <DataTableHead>Size</DataTableHead>
              </tr>
            </thead>
            <tbody>
              {data.attachments.map(({ id, name, mimeType, size }) => (
                <tr key={id}>
                  <DataTableCell label="Name">{name}</DataTableCell>
                  <DataTableCell label="Type" isEmpty={!mimeType}>
                    {mimeType}
                  </DataTableCell>
                  <DataTableCell label="Size" isNowrap>
                    {formatFileSize(size)}
                  </DataTableCell>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </Section>
      )}
      <Section aria-labelledby="conversation-heading">
        <SectionHeading id="conversation-heading">Conversation</SectionHeading>
        {data.messages.length === 0 ? (
          <EmptyState>No messages.</EmptyState>
        ) : (
          <div className={styles.messages}>
            {data.messages.map((message) => (
              <Message key={message.id} message={message} />
            ))}
          </div>
        )}
      </Section>
    </>
  );
}

function Message({ message: { date, author, internal, html, attachments } }: { message: TicketMessage }) {
  return (
    <Panel role="article" aria-label={`${internal ? "Internal note" : "Message"} from ${author || "unknown"}`}>
      <div className={styles.message__header}>
        <strong className={styles.message__author}>{author || "Unknown"}</strong>
        <Time isoString={date} format="day" />
        {internal && <Tag>Internal note</Tag>}
      </div>
      {html && <RichText html={html} />}
      {attachments.length > 0 && <p className={styles.message__files}>{attachments.join(", ")}</p>}
    </Panel>
  );
}
