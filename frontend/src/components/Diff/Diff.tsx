import type { ComponentProps } from "react";
import { mergeClassName } from "@/lib/class-names";
import { type DiffBlock, type DiffPart, diffTexts } from "@/lib/text-diff";
import styles from "./Diff.module.css";

export type DiffProps = Omit<ComponentProps<"div">, "children"> & {
  before: string;
  after: string;
  // Shows the versions side by side below these headings instead of in one text.
  headings?: { before: string; after: string };
};

// Compares two plain texts, e.g. Markdown. Changes in one text differ by more than their color.
export function Diff({ before, after, headings, className, ...props }: DiffProps) {
  const blocks = diffTexts(before, after);

  if (!headings) {
    return (
      <div className={mergeClassName(styles.diff, className)} {...props}>
        <DiffText blocks={blocks} />
      </div>
    );
  }

  return (
    <div className={mergeClassName(styles["diff-columns"], className)} {...props}>
      <div>
        <p className={styles.diff__heading}>{headings.before}</p>
        <div className={styles.diff}>
          <DiffText blocks={blocks} without="added" />
        </div>
      </div>
      <div>
        <p className={styles.diff__heading}>{headings.after}</p>
        <div className={styles.diff}>
          <DiffText blocks={blocks} without="removed" />
        </div>
      </div>
    </div>
  );
}

function DiffText({ blocks, without }: { blocks: DiffBlock[]; without?: DiffPart["type"] }) {
  return blocks.map((block, index) =>
    "hiddenLines" in block ? (
      <p key={index} className={styles.diff__gap} lang="en">
        {block.hiddenLines} unchanged lines
      </p>
    ) : (
      block.parts.map(({ type, text }, part) => {
        if (type === without) {
          return null;
        }

        const key = `${index}-${part}`;

        if (type === "same") {
          return <span key={key}>{text}</span>;
        }

        // Side by side both versions are valid texts, so nothing is struck through.
        if (without) {
          return (
            <mark key={key} className={styles.diff__marked}>
              {text}
            </mark>
          );
        }

        return type === "added" ? (
          <ins key={key} className={styles.diff__marked}>
            {text}
          </ins>
        ) : (
          <del key={key} className={styles.diff__removed}>
            {text}
          </del>
        );
      })
    ),
  );
}
