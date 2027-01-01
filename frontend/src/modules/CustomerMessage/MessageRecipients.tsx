import { Alert } from "@/components/Alert/Alert";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { RecipientList, RecipientListItem } from "@/components/RecipientList/RecipientList";
import type { MessageRecipient } from "@/lib/customer-messages";
import { ticketErrorMessage } from "@/lib/ticket-errors";

export type MessageRecipientsProps = {
  // Undefined while they load or after an error.
  recipients: MessageRecipient[] | undefined;
  error: unknown;
};

// Who gets the message as Odoo determines it.
export function MessageRecipients({ recipients, error }: MessageRecipientsProps) {
  return (
    <Field>
      <Field.Label nativeLabel={false} render={<span />}>
        Recipients
      </Field.Label>
      {error ? <Alert variant="error">{ticketErrorMessage(error)}</Alert> : null}
      {!recipients && !error && <Loading>Loading recipients …</Loading>}
      {recipients?.length === 0 && <Alert variant="error">Nobody would get the message. Add a follower in Odoo and reload.</Alert>}
      {recipients && recipients.length > 0 && (
        <RecipientList aria-label="Recipients">
          {recipients.map(({ id, name, email, delivery }) => (
            <RecipientListItem key={id} name={name} email={email} isInbox={delivery === "inbox"} />
          ))}
        </RecipientList>
      )}
    </Field>
  );
}
