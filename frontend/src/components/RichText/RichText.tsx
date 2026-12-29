import type { ComponentProps } from "react";
import { mergeClassName } from "@/lib/class-names";
import styles from "./RichText.module.css";

export type RichTextProps = Omit<ComponentProps<"div">, "children" | "dangerouslySetInnerHTML"> & {
  // Only HTML the API has cleaned, e.g. a description from Odoo. It is not checked again here.
  html: string;
};

// Formatted text from Odoo, with its checklists.
export function RichText({ html, className, ...props }: RichTextProps) {
  return (
    <div
      className={mergeClassName(styles["rich-text"], className)}
      lang="de"
      dangerouslySetInnerHTML={{ __html: html }}
      {...props}
    />
  );
}
