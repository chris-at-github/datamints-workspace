import { useState } from "react";
import type { WaitingFile } from "@/lib/ticket-files";

export type FileFailure = { name: string; reason: unknown };

// Uploads files one after another; a refused file does not stop the others.
export function useFileUpload(upload: (file: File) => Promise<WaitingFile>) {
  const [isUploading, setIsUploading] = useState(false);
  const [failures, setFailures] = useState<FileFailure[]>([]);

  // Returns the files the API took.
  async function uploadAll(files: File[]): Promise<WaitingFile[]> {
    const uploaded: WaitingFile[] = [];
    const failed: FileFailure[] = [];
    setIsUploading(true);
    setFailures([]);

    for (const file of files) {
      try {
        uploaded.push(await upload(file));
      } catch (reason) {
        failed.push({ name: file.name, reason });
      }
    }

    setFailures(failed);
    setIsUploading(false);

    return uploaded;
  }

  return { isUploading, failures, uploadAll };
}
