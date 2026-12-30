import { diffLines, diffWordsWithSpace } from "diff";

export type DiffPart = { type: "same" | "added" | "removed"; text: string };

// Parts of the text one after another, or the number of unchanged lines left out in between.
export type DiffBlock = { parts: DiffPart[] } | { hiddenLines: number };

// Unchanged lines shown before and after a change.
const CONTEXT_LINES = 2;
// Below this share of common text the versions are easier to read one after the other.
const MIN_COMMON_SHARE = 0.3;
// In ms. Comparing words of very long texts could block the page.
const TIMEOUT = 300;

function diffWords(before: string, after: string): DiffPart[] {
  const whole: DiffPart[] = [
    { type: "removed", text: before },
    { type: "added", text: after },
  ];
  const changes = diffWordsWithSpace(before, after, { timeout: TIMEOUT });

  if (!changes) {
    return whole;
  }

  const common = changes.reduce((length, { added, removed, value }) => (added || removed ? length : length + value.trim().length), 0);

  return common < Math.max(before.length, after.length) * MIN_COMMON_SHARE
    ? whole
    : changes.map(({ added, removed, value }) => ({ type: added ? "added" : removed ? "removed" : "same", text: value }));
}

function hideLines(text: string, isFirst: boolean, isLast: boolean): DiffBlock[] {
  const lines = text.split(/(?<=\n)/);
  const before = isFirst ? 0 : CONTEXT_LINES;
  const after = isLast ? 0 : CONTEXT_LINES;
  const hiddenLines = lines.length - before - after;

  // One line takes as much space as the note about it.
  if (hiddenLines < 2) {
    return [{ parts: [{ type: "same", text }] }];
  }

  const blocks: DiffBlock[] = [
    { parts: [{ type: "same", text: lines.slice(0, before).join("") }] },
    { hiddenLines },
    { parts: [{ type: "same", text: lines.slice(lines.length - after).join("") }] },
  ];

  return blocks.filter((block) => !("parts" in block) || block.parts[0].text !== "");
}

// Compares two texts by lines and marks the changed words inside of changed lines. Empty without a change.
export function diffTexts(before: string, after: string): DiffBlock[] {
  if (before === after) {
    return [];
  }

  // The last line is a line like the others.
  const changes = diffLines(before && `${before}\n`, after && `${after}\n`);
  const blocks: DiffBlock[] = [];

  for (let index = 0; index < changes.length; index += 1) {
    const { added, removed, value } = changes[index];
    const next = changes.at(index + 1);

    if (removed && next?.added) {
      blocks.push({ parts: diffWords(value, next.value) });
      index += 1;
    } else if (added || removed) {
      blocks.push({ parts: [{ type: added ? "added" : "removed", text: value }] });
    } else {
      blocks.push(...hideLines(value, index === 0, index === changes.length - 1));
    }
  }

  return blocks;
}
