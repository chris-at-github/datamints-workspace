import { PencilIcon } from "lucide-react";
import type { ReactNode } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Loading } from "@/components/Loading/Loading";
import { Panel } from "@/components/Panel/Panel";
import { RichText } from "@/components/RichText/RichText";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Tag } from "@/components/Tag/Tag";
import { Time } from "@/components/Time/Time";
import { formatDayDateTime } from "@/lib/date";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { TicketConversation as Conversation, TicketMessage } from "@/lib/tickets";
import type { LoadState } from "@/lib/use-load";
import styles from "./TicketDetail.module.css";

export type TicketConversationProps = Pick<LoadState<Conversation>, "data" | "error"> & {
  // Next to the heading.
  action?: ReactNode;
  // Offered for messages the user can change.
  onEdit?: (message: TicketMessage) => void;
};

// Messages, loaded after the head of the page.
export function TicketConversation({ data, error, action, onEdit }: TicketConversationProps) {
  return (
    <Section aria-labelledby="conversation-heading">
      <div className={styles.conversation__header}>
        <SectionHeading id="conversation-heading" className={styles.conversation__heading}>Conversation</SectionHeading>
        {action}
      </div>
      {error ? <Alert variant="error">{ticketErrorMessage(error)}</Alert> : null}
      {!data && !error && <Loading>Loading conversation …</Loading>}
      {data?.messages.length === 0 && <EmptyState>No messages.</EmptyState>}
      {data && data.messages.length > 0 && (
        <div className={styles.messages}>
          {data.messages.map((message) => (
            <Message key={message.id} message={message} onEdit={onEdit} />
          ))}
        </div>
      )}
    </Section>
  );
}

type MessageProps = Pick<TicketConversationProps, "onEdit"> & { message: TicketMessage };

function Message({ message, onEdit }: MessageProps) {
  const { date, author, internal, html, attachments, editable, byAssistant } = message;

  return (
    <Panel role="article" aria-label={`${internal ? "Internal note" : "Message"} from ${author || "unknown"}`}>
      <div className={styles.message__header}>
        <strong className={styles.message__author}>{author || "Unknown"}</strong>
        <Time isoString={date} format="day" />
        {internal && <Tag>Internal note</Tag>}
        {byAssistant && <Tag>Claude</Tag>}
        {editable && onEdit && (
          <Button.Icon
            size="small"
            variant="ghost"
            icon={PencilIcon}
            className={styles.message__edit}
            aria-label={`Edit note, ${formatDayDateTime(date)}`}
            data-tooltip="Edit"
            data-tooltip-align="end"
            onClick={() => onEdit(message)}
          />
        )}
      </div>
      {html && <RichText html={html} />}
      {attachments.length > 0 && <p className={styles.message__files}>{attachments.join(", ")}</p>}
    </Panel>
  );
}
