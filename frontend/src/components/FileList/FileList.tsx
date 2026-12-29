import { FileIcon } from "lucide-react";
import type { ComponentProps, ReactNode } from "react";
import { Icon } from "@/components/Icon/Icon";
import { mergeClassName } from "@/lib/class-names";
import { formatFileSize } from "@/lib/file-size";
import styles from "./FileList.module.css";

export function FileList({ className, ...props }: ComponentProps<"ul">) {
  return <ul className={mergeClassName(styles["file-list"], className)} {...props} />;
}

export type FileListItemProps = {
  name: string;
  // In bytes.
  size: number;
  // Usually a Tag.
  status?: ReactNode;
  // Small buttons only.
  actions?: ReactNode;
};

export function FileListItem({ name, size, status, actions }: FileListItemProps) {
  return (
    <li className={styles["file-list__item"]}>
      <Icon icon={FileIcon} />
      <span className={styles["file-list__main"]}>
        <span className={styles["file-list__name"]}>{name}</span>
        <span className={styles["file-list__size"]}>{formatFileSize(size)}</span>
        {status}
      </span>
      {actions && <span className={styles["file-list__actions"]}>{actions}</span>}
    </li>
  );
}
