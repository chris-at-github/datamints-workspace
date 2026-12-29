import { XIcon } from "lucide-react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { FileList, FileListItem } from "@/components/FileList/FileList";
import { Tag } from "@/components/Tag/Tag";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { WaitingFile, WaitingFileState } from "@/lib/ticket-files";
import type { FileFailure } from "./use-file-upload";

export type WaitingFilesProps = {
  files: WaitingFile[];
  // Labels of the states; a state without a label shows none.
  states?: Partial<Record<WaitingFileState, string>>;
  disabled?: boolean;
  onRemove: (file: WaitingFile) => void;
};

// Files that are not in Odoo yet.
export function WaitingFiles({ files, states = {}, disabled, onRemove }: WaitingFilesProps) {
  if (files.length === 0) {
    return null;
  }

  return (
    <FileList aria-label="Files that are not in Odoo yet">
      {files.map((file) => (
        <FileListItem
          key={file.id}
          name={file.name}
          size={file.size}
          status={states[file.state] && <Tag>{states[file.state]}</Tag>}
          actions={
            file.state === "waiting" && (
              <Button.Icon
                size="small"
                variant="ghost"
                icon={XIcon}
                aria-label={`Remove ${file.name}`}
                data-tooltip="Remove"
                data-tooltip-align="end"
                disabled={disabled}
                onClick={() => onRemove(file)}
              />
            )
          }
        />
      ))}
    </FileList>
  );
}

export function FileFailures({ failures }: { failures: FileFailure[] }) {
  return failures.map(({ name, reason }, index) => (
    <Alert key={index} variant="error">
      {name}: {ticketErrorMessage(reason)}
    </Alert>
  ));
}
