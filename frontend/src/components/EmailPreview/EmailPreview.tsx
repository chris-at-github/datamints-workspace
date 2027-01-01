import type { ComponentProps } from "react";
import { RichText } from "@/components/RichText/RichText";
import { mergeClassName } from "@/lib/class-names";
import styles from "./EmailPreview.module.css";

export type EmailPreviewProps = Omit<ComponentProps<"div">, "children"> & {
  // Names the preview for screen readers.
  "aria-label": string;
  // Only HTML the API has cleaned, see RichText.
  html: string;
  // Without the height of a text field next to it.
  isCompact?: boolean;
};

// The text of a mail as the recipient gets it.
export function EmailPreview({ html, isCompact, className, ...props }: EmailPreviewProps) {
  return (
    <div className={mergeClassName(styles["email-preview"], isCompact ? styles["email-preview--compact"] : undefined, className)} role="group" {...props}>
      <RichText html={html} />
    </div>
  );
}
