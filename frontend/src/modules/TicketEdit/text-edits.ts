import type { DraftTexts } from "@/lib/ticket-drafts";
import { TEXT_FIELDS, type TextField, type TicketTexts, type TicketTextsChange } from "@/lib/ticket-texts";

export const toEdits = (texts: TicketTexts): DraftTexts => ({
  title: texts.title.text ?? "",
  description: texts.description.text ?? "",
  internalDescription: texts.internalDescription.text ?? "",
});

// Fields with another text than in Odoo. The API removes spaces around a text, so they are no change.
export const getChangedFields = (base: TicketTexts, edits: DraftTexts): TextField[] =>
  TEXT_FIELDS.filter((field) => base[field].text !== null && edits[field].trim() !== base[field].text?.trim());

export function toChange(base: TicketTexts, edits: DraftTexts): TicketTextsChange {
  const fields = getChangedFields(base, edits);

  return {
    ...Object.fromEntries(fields.map((field) => [field, { text: edits[field].trim(), hash: base[field].hash }])),
    // Named in the dialog the user confirms.
    acceptFormattingLoss: fields.some((field) => base[field].losses.length > 0),
  };
}

// Changed fields that somebody else has changed, too, into another text.
export const getConflicts = (base: TicketTexts, latest: TicketTexts, edits: DraftTexts): TextField[] =>
  getChangedFields(base, edits).filter(
    (field) => base[field].hash !== latest[field].hash && latest[field].text?.trim() !== edits[field].trim(),
  );

// The edits on top of the latest version: fields the user did not change follow Odoo, and so do the
// given ones. The own text of all other fields stays.
export function rebaseEdits(base: TicketTexts, latest: TicketTexts, edits: DraftTexts, reloaded: TextField[] = []): DraftTexts {
  const changed = getChangedFields(base, edits);
  const followsOdoo = (field: TextField) => reloaded.includes(field) || !changed.includes(field);
  const latestEdits = toEdits(latest);

  return {
    title: followsOdoo("title") ? latestEdits.title : edits.title,
    description: followsOdoo("description") ? latestEdits.description : edits.description,
    internalDescription: followsOdoo("internalDescription") ? latestEdits.internalDescription : edits.internalDescription,
  };
}
