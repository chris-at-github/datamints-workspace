export type StageOption = { id: number; name: string };

// The stages a ticket can go to together with a message or note.
export type StageSelection = {
  // Null if the ticket has no stage.
  current: StageOption | null;
  // Without the current stage.
  options: StageOption[];
  // The option the AI proposes, null to keep the stage.
  proposed: number | null;
  // The option that closes the ticket.
  closing: number | null;
  // Null if Odoo did not tell.
  openSubtasks: number | null;
};

// What the AI can propose, independent of the names in Odoo.
export type KnownStage = "in_progress" | "acceptance" | "waiting" | "done";

// Why the stage did not change, although the text is in Odoo.
export type StageProblem = "changed_meanwhile" | "unavailable" | "failed";

export type StageChoiceValue = {
  selection: StageSelection;
  // Null keeps the stage.
  chosen: number | null;
};

// For the API, which compares the stage the user saw with the one in Odoo.
export type ChosenStage = { id: number; seen: number | null };

export const getChosenStage = ({ selection, chosen }: StageChoiceValue): ChosenStage | null =>
  chosen === null ? null : { id: chosen, seen: selection.current?.id ?? null };

// What the user chose, null as long as the proposal counts.
export type StageDecision = { chosen: number | null };

// A stage the ticket can no longer go to counts as unchanged, never as another one.
export const applyStageDecision = (selection: StageSelection, decision: StageDecision | null): StageChoiceValue => {
  const chosen = decision ? decision.chosen : selection.proposed;

  return { selection, chosen: selection.options.some(({ id }) => id === chosen) ? chosen : null };
};
