import { RefreshCwIcon } from "lucide-react";
import { useId, useRef, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { DataTable, DataTableCell, DataTableHead } from "@/components/DataTable/DataTable";
import { FileUpload } from "@/components/FileUpload/FileUpload";
import { Section, SectionHeading } from "@/components/Section/Section";
import { formatFileSize } from "@/lib/file-size";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import {
  FILE_EXTENSIONS,
  loadTicketFiles,
  removeFile,
  transferFiles,
  uploadTicketFile,
  type WaitingFile,
} from "@/lib/ticket-files";
import type { TicketAttachment, TicketKey } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import { useFileUpload } from "@/modules/TicketFiles/use-file-upload";
import { FileFailures, WaitingFiles } from "@/modules/TicketFiles/WaitingFiles";
import styles from "./TicketDetail.module.css";

const STATES = { waiting: "Not transferred", transferring: "Transferring", unclear: "Not confirmed" };

export type TicketAttachmentsProps = {
  ticket: TicketKey;
  // Empty while they load.
  attachments: TicketAttachment[];
  canAdd: boolean;
  // Odoo has new files.
  onTransfer: () => void;
};

// Files in Odoo and own files that did not arrive there yet.
export function TicketAttachments({ ticket, attachments, canAdd, onTransfer }: TicketAttachmentsProps) {
  const headingId = useId();
  const groupRef = useRef<HTMLDivElement>(null);
  const waiting = useLoad("files", () => loadTicketFiles(ticket));
  const upload = useFileUpload((file) => uploadTicketFile(ticket, file));
  const [isPending, setIsPending] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [refusal, setRefusal] = useState<string | null>(null);
  const files = waiting.data ?? [];
  const isBusy = isPending || upload.isUploading;

  async function run(action: () => Promise<void>) {
    setIsPending(true);
    setError(null);
    setRefusal(null);

    try {
      await action();
    } catch (reason) {
      setError(reason);
    }

    // Also after an error, the files may have another state now.
    waiting.reload();
    setIsPending(false);
  }

  const transfer = () =>
    run(async () => {
      const result = await transferFiles(ticket);
      setRefusal(result.refusal);
      onTransfer();
    });

  async function handleSelect(selected: File[]) {
    if ((await upload.uploadAll(selected)).length > 0) {
      await transfer();
    }
  }

  // The button that had the focus may be gone afterwards.
  async function runAndFocus(action: () => Promise<void>) {
    await action();
    groupRef.current?.focus();
  }

  if (!canAdd && attachments.length === 0 && files.length === 0 && !waiting.error) {
    return null;
  }

  return (
    <Section aria-labelledby={headingId}>
      <SectionHeading id={headingId}>Attachments</SectionHeading>
      <div ref={groupRef} role="group" aria-labelledby={headingId} tabIndex={-1} className={styles.attachments}>
        <WaitingFiles
          files={files}
          states={STATES}
          disabled={isBusy}
          onRemove={(file: WaitingFile) => void runAndFocus(() => run(() => removeFile(file.id)))}
        />
        <FileFailures failures={upload.failures} />
        {refusal !== null && <Alert variant="error">Odoo did not accept a file. {refusal}</Alert>}
        {(error ?? waiting.error) ? <Alert variant="error">{ticketErrorMessage(error ?? waiting.error)}</Alert> : null}
        {files.length > 0 && (
          <Button
            icon={RefreshCwIcon}
            isLoading={isPending}
            disabled={isBusy}
            className={styles.attachments__retry}
            onClick={() => void runAndFocus(transfer)}
          >
            Retry
          </Button>
        )}
        {canAdd && <FileUpload extensions={FILE_EXTENSIONS} isLoading={isBusy} onSelect={(selected) => void handleSelect(selected)} />}
      </div>
      {attachments.length > 0 && (
        <DataTable>
          <thead>
            <tr>
              <DataTableHead isWide>Name</DataTableHead>
              <DataTableHead>Type</DataTableHead>
              <DataTableHead>Size</DataTableHead>
            </tr>
          </thead>
          <tbody>
            {attachments.map(({ id, name, mimeType, size, url }) => (
              <tr key={id}>
                <DataTableCell label="Name">
                  <a href={url} target="_blank" rel="noopener noreferrer" aria-label={`Download ${name} from Odoo (new tab)`}>
                    {name}
                  </a>
                </DataTableCell>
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
      )}
    </Section>
  );
}
