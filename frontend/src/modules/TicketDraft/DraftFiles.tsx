import { useId, useRef, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Composer, ComposerHeader } from "@/components/Composer/Composer";
import { FileUpload } from "@/components/FileUpload/FileUpload";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { FILE_EXTENSIONS, removeFile, type WaitingFile } from "@/lib/ticket-files";
import { FileFailures, WaitingFiles } from "@/modules/TicketFiles/WaitingFiles";
import type { useFileUpload } from "@/modules/TicketFiles/use-file-upload";

export type DraftFilesProps = {
  files: WaitingFile[];
  upload: ReturnType<typeof useFileUpload>;
  isLocked: boolean;
  onAdd: (files: WaitingFile[]) => void;
  onRemove: (file: WaitingFile) => void;
};

// Files that go to Odoo with the ticket.
export function DraftFiles({ files, upload, isLocked, onAdd, onRemove }: DraftFilesProps) {
  const headingId = useId();
  const groupRef = useRef<HTMLDivElement>(null);
  const [error, setError] = useState<unknown>(null);

  async function handleRemove(file: WaitingFile) {
    setError(null);

    try {
      await removeFile(file.id);
      onRemove(file);
    } catch (reason) {
      setError(reason);
    }

    // The button that had the focus is gone.
    groupRef.current?.focus();
  }

  return (
    <Section aria-labelledby={headingId}>
      <Panel>
        <ComposerHeader>
          <SectionHeading id={headingId}>Files</SectionHeading>
        </ComposerHeader>
        <Composer ref={groupRef} role="group" aria-labelledby={headingId} tabIndex={-1}>
          <WaitingFiles files={files} disabled={isLocked} onRemove={(file) => void handleRemove(file)} />
          <FileFailures failures={upload.failures} />
          {error !== null && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
          <FileUpload
            extensions={FILE_EXTENSIONS}
            isLoading={upload.isUploading}
            disabled={isLocked}
            onSelect={(selected) => void upload.uploadAll(selected).then(onAdd)}
          />
        </Composer>
      </Panel>
    </Section>
  );
}
