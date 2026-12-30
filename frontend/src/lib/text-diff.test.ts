import { expect, it } from "vitest";
import { diffTexts } from "./text-diff";

it("finds no change in equal texts", () => {
  expect(diffTexts("One", "One")).toEqual([]);
});

it("marks changed words", () => {
  expect(diffTexts("The old header stays", "The new header stays")).toEqual([
    {
      parts: [
        { type: "same", text: "The " },
        { type: "removed", text: "old" },
        { type: "added", text: "new" },
        { type: "same", text: " header stays\n" },
      ],
    },
  ]);
});

it("marks added and removed lines", () => {
  expect(diffTexts("One\nTwo", "One\nTwo\nThree")).toEqual([
    { parts: [{ type: "same", text: "One\nTwo\n" }] },
    { parts: [{ type: "added", text: "Three\n" }] },
  ]);
  expect(diffTexts("One", "")).toEqual([{ parts: [{ type: "removed", text: "One\n" }] }]);
});

it("shows texts with little in common one after the other", () => {
  expect(diffTexts("Completely different words", "Nothing alike here")).toEqual([
    {
      parts: [
        { type: "removed", text: "Completely different words\n" },
        { type: "added", text: "Nothing alike here\n" },
      ],
    },
  ]);
});

it("hides unchanged lines far from a change", () => {
  const lines = Array.from({ length: 10 }, (_, index) => `Line ${index}`);

  expect(diffTexts(lines.join("\n"), [...lines, "New"].join("\n"))).toEqual([
    { hiddenLines: 8 },
    { parts: [{ type: "same", text: "Line 8\nLine 9\n" }] },
    { parts: [{ type: "added", text: "New\n" }] },
  ]);
});
