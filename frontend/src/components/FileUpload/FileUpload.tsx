import { PaperclipIcon } from "lucide-react";
import { type DragEvent, useEffect, useRef, useState } from "react";
import { Button } from "@/components/Button";
import { mergeClassName } from "@/lib/class-names";
import styles from "./FileUpload.module.css";

export type FileUploadProps = {
  // At least one file, chosen with the button or dropped on the area.
  onSelect: (files: File[]) => void;
  // Offered by the file dialog, e.g. [".pdf", ".png"]. Dropped files are not checked.
  extensions?: readonly string[];
  isLoading?: boolean;
  disabled?: boolean;
  className?: string;
};

const hasFiles = (event: { dataTransfer: DataTransfer | null }) => event.dataTransfer?.types.includes("Files") ?? false;

export function FileUpload({ onSelect, extensions, isLoading, disabled, className }: FileUploadProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [isDragging, setIsDragging] = useState(false);
  const isDisabled = Boolean(disabled || isLoading);

  // A file dropped next to the area would replace the page.
  useEffect(() => {
    const keepPage = (event: globalThis.DragEvent) => {
      if (hasFiles(event)) {
        event.preventDefault();
      }
    };

    document.addEventListener("dragover", keepPage);
    document.addEventListener("drop", keepPage);

    return () => {
      document.removeEventListener("dragover", keepPage);
      document.removeEventListener("drop", keepPage);
    };
  }, []);

  function select(files: FileList | null) {
    if (files && files.length > 0 && !isDisabled) {
      onSelect(Array.from(files));
    }
  }

  function handleDragLeave({ currentTarget, relatedTarget }: DragEvent) {
    // Not when moving to an element inside.
    if (!(relatedTarget instanceof Node) || !currentTarget.contains(relatedTarget)) {
      setIsDragging(false);
    }
  }

  return (
    <div
      className={mergeClassName(styles["file-upload"], className)}
      data-dragging={isDragging && !isDisabled ? "" : undefined}
      onDragEnter={(event) => setIsDragging(hasFiles(event))}
      onDragLeave={handleDragLeave}
      onDrop={({ dataTransfer }) => {
        setIsDragging(false);
        select(dataTransfer.files);
      }}
    >
      {/* The button opens the file dialog, so it looks and behaves like every other button. */}
      <input
        ref={inputRef}
        type="file"
        aria-label="Files"
        accept={extensions?.join(",")}
        multiple
        hidden
        onChange={({ currentTarget }) => {
          select(currentTarget.files);
          // The same file can be chosen again.
          currentTarget.value = "";
        }}
      />
      <Button icon={PaperclipIcon} isLoading={isLoading} disabled={isDisabled} focusableWhenDisabled onClick={() => inputRef.current?.click()}>
        Add files
      </Button>
      <span className={styles["file-upload__hint"]}>or drop them here</span>
    </div>
  );
}
