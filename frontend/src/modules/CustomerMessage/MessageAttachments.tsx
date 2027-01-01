import { useRef } from "react";
import { Alert } from "@/components/Alert/Alert";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Field } from "@/components/Field";
import { FileUpload } from "@/components/FileUpload/FileUpload";
import { Tag } from "@/components/Tag/Tag";
import { LARGE_ATTACHMENTS_BYTES } from "@/lib/customer-messages";
import { formatFileSize } from "@/lib/file-size";
import { FILE_EXTENSIONS, type WaitingFile } from "@/lib/ticket-files";
import type { TicketAttachment } from "@/lib/tickets";
import type { FileFailure } from "@/modules/TicketFiles/use-file-upload";
import { FileFailures, WaitingFiles } from "@/modules/TicketFiles/WaitingFiles";
import styles from "./CustomerMessage.module.css";

export type MessageAttachmentsProps = {
  // Of the ticket, they are only linked.
  attachments: TicketAttachment[];
  chosenIds: number[];
  // New ones, uploaded to Odoo when the message is sent.
  files: WaitingFile[];
  failures: FileFailure[];
  isLocked: boolean;
  isUploading: boolean;
  onChoose: (ids: number[]) => void;
  onAdd: (files: File[]) => void;
  onRemove: (file: WaitingFile) => Promise<void>;
};

// What goes out with the message.
export function MessageAttachments({
  attachments,
  chosenIds,
  files,
  failures,
  isLocked,
  isUploading,
  onChoose,
  onAdd,
  onRemove,
}: MessageAttachmentsProps) {
  const groupRef = useRef<HTMLDivElement>(null);
  const chosen = attachments.filter(({ id }) => chosenIds.includes(id));

  async function handleRemove(file: WaitingFile) {
    await onRemove(file);
    // The button that had the focus is gone.
    groupRef.current?.focus();
  }

  return (
    <div ref={groupRef} role="group" aria-label="Attachments of the message" tabIndex={-1} className={styles.attachments}>
      {attachments.length > 0 && (
        <Field.Set legend="Attachments of the ticket">
          {attachments.map(({ id, name, size, internal }) => (
            <CheckboxField
              key={id}
              checked={chosenIds.includes(id)}
              disabled={isLocked}
              onCheckedChange={(isChosen) => onChoose(isChosen ? [...chosenIds, id] : chosenIds.filter((other) => other !== id))}
            >
              <span className={styles.attachment}>
                <span className={styles.attachment__name}>{name}</span>
                <span className={styles.attachment__size}>{formatFileSize(size)}</span>
                {internal && <Tag>Internal note</Tag>}
              </span>
            </CheckboxField>
          ))}
        </Field.Set>
      )}
      <WaitingFiles files={files} disabled={isLocked} onRemove={(file) => void handleRemove(file)} />
      <FileFailures failures={failures} />
      <LargeAttachments sizes={[...chosen, ...files].map(({ size }) => size)} />
      <FileUpload extensions={FILE_EXTENSIONS} disabled={isLocked} isLoading={isUploading} onSelect={onAdd} />
    </div>
  );
}

// Sending stays possible.
export function LargeAttachments({ sizes }: { sizes: number[] }) {
  const total = sizes.reduce((sum, size) => sum + size, 0);

  return total > LARGE_ATTACHMENTS_BYTES ? (
    <Alert variant="warning">The attachments have {formatFileSize(total)}. Large mails may not arrive.</Alert>
  ) : null;
}
