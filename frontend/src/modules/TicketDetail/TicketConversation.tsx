import { Alert } from "@/components/Alert/Alert";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Loading } from "@/components/Loading/Loading";
import { Panel } from "@/components/Panel/Panel";
import { RichText } from "@/components/RichText/RichText";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Tag } from "@/components/Tag/Tag";
import { Time } from "@/components/Time/Time";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { TicketConversation as Conversation, TicketMessage } from "@/lib/tickets";
import type { LoadState } from "@/lib/use-load";
import styles from "./TicketDetail.module.css";

// Messages, loaded after the head of the page.
export function TicketConversation({ data, error }: Pick<LoadState<Conversation>, "data" | "error">) {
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
