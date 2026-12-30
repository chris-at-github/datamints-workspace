import { expect, it } from "vitest";
import type { TicketTexts } from "@/lib/ticket-texts";
import { getChangedFields, getConflicts, rebaseEdits, toChange, toEdits } from "./text-edits";

const createTexts = (title: string, description: string | null, internalDescription = ""): TicketTexts => ({
  title: { text: title, hash: `hash of ${title}`, losses: [] },
  description: { text: description, hash: `hash of ${description}`, losses: ["color"] },
  internalDescription: { text: internalDescription, hash: `hash of ${internalDescription}`, losses: [] },
});

const base = createTexts("Login", "Text");

it("only sends changed fields with their version", () => {
  expect(toChange(base, { title: " Login ", description: "New ", internalDescription: "" })).toEqual({
    description: { text: "New", hash: "hash of Text" },
    acceptFormattingLoss: true,
  });
  expect(toChange(base, { ...toEdits(base), title: "New" }).acceptFormattingLoss).toBe(false);
});

it("never changes a text that is too long to be shown", () => {
  const texts = createTexts("Login", null);

  expect(getChangedFields(texts, { ...toEdits(texts), description: "New" })).toEqual([]);
});

it("finds conflicts only in fields both have changed", () => {
  const latest = createTexts("Login", "From Ben", "Internal from Ben");

  expect(getConflicts(base, latest, { ...toEdits(base), description: "Mine" })).toEqual(["description"]);
  expect(getConflicts(base, latest, { ...toEdits(base), title: "Mine" })).toEqual([]);
  // E.g. a change whose answer got lost.
  expect(getConflicts(base, latest, { ...toEdits(base), description: "From Ben" })).toEqual([]);
});

it("keeps own changes and takes over the others from Odoo", () => {
  const latest = createTexts("Login", "From Ben", "Internal from Ben");
  const edits = { title: "Mine", description: "Mine", internalDescription: "" };

  expect(rebaseEdits(base, latest, edits)).toEqual({ title: "Mine", description: "Mine", internalDescription: "Internal from Ben" });
  expect(rebaseEdits(base, latest, edits, ["description"])).toEqual({
    title: "Mine",
    description: "From Ben",
    internalDescription: "Internal from Ben",
  });
});
