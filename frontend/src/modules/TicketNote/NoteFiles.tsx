import { XIcon } from "lucide-react";
import { useRef } from "react";
import { Button } from "@/components/Button";
import { FileList, FileListItem } from "@/components/FileList/FileList";
import { FileUpload } from "@/components/FileUpload/FileUpload";
import { FILE_EXTENSIONS } from "@/lib/ticket-files";
import type { FileFailure } from "@/modules/TicketFiles/use-file-upload";
import { FileFailures } from "@/modules/TicketFiles/WaitingFiles";
import styles from "./TicketNote.module.css";
import type { NoteFile } from "./use-note-draft";

export type NoteFilesProps = {
  files: NoteFile[];
  failures: FileFailure[];
  isLocked: boolean;
  onAdd: (files: File[]) => void;
  onRemove: (file: NoteFile) => Promise<void>;
};

// Files that go to Odoo with the note.
export function NoteFiles({ files, failures, isLocked, onAdd, onRemove }: NoteFilesProps) {
  const groupRef = useRef<HTMLDivElement>(null);

  async function handleRemove(file: NoteFile) {
    await onRemove(file);
    // The button that had the focus is gone.
    groupRef.current?.focus();
  }

  return (
    <div ref={groupRef} role="group" aria-label="Files of the note" tabIndex={-1} className={styles.files}>
      {files.length > 0 && (
        <FileList aria-label="Files of the note">
          {files.map((file) => (
            <FileListItem
              key={file.key}
              name={file.name}
              size={file.size}
              actions={
                <Button.Icon
                  size="small"
                  variant="ghost"
                  icon={XIcon}
                  aria-label={`Remove ${file.name}`}
                  data-tooltip="Remove"
                  data-tooltip-align="end"
                  disabled={isLocked}
                  onClick={() => void handleRemove(file)}
                />
              }
            />
          ))}
        </FileList>
      )}
      <FileFailures failures={failures} />
      <FileUpload extensions={FILE_EXTENSIONS} disabled={isLocked} onSelect={onAdd} />
    </div>
  );
}
