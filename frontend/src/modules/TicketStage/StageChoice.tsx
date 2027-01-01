import { useId } from "react";
import { Choice, ChoiceGroup } from "@/components/Choice/Choice";
import { Field } from "@/components/Field";
import { Segmented } from "@/components/Segmented/Segmented";
import type { StageChoiceValue } from "@/lib/ticket-stages";

// More options would not fit as tiles.
const MAX_TILES = 4;
const UNCHANGED = "unchanged";

export type StageChoiceProps = {
  label: string;
  value: StageChoiceValue;
  disabled?: boolean;
  onChange: (chosen: number | null) => void;
};

// Where the ticket goes with a message or note. Shows nothing if its stage cannot change.
export function StageChoice({ label, value: { selection, chosen }, disabled, onChange }: StageChoiceProps) {
  const name = useId();

  if (selection.options.length === 0) {
    return null;
  }

  const options = [
    { value: UNCHANGED, label: selection.current ? `${selection.current.name} (unchanged)` : "Unchanged" },
    ...selection.options.map((option) => ({ value: String(option.id), label: option.name })),
  ];
  const value = chosen === null ? UNCHANGED : String(chosen);
  const openSubtasks = chosen !== null && chosen === selection.closing ? (selection.openSubtasks ?? 0) : 0;
  const handleChange = (changed: string) => onChange(changed === UNCHANGED ? null : Number(changed));

  return (
    <Field.Set legend={label}>
      {options.length <= MAX_TILES ? (
        <Segmented aria-label={label} options={options} value={value} disabled={disabled} onValueChange={handleChange} />
      ) : (
        <ChoiceGroup aria-label={label}>
          {options.map((option) => (
            <Choice
              key={option.value}
              name={name}
              value={option.value}
              checked={option.value === value}
              disabled={disabled}
              onChange={() => handleChange(option.value)}
            >
              {option.label}
            </Choice>
          ))}
        </ChoiceGroup>
      )}
      {selection.proposed !== null && <Field.SetHint>Proposed by the AI.</Field.SetHint>}
      {/* Always there, so a screen reader announces a new text. */}
      <div role="status">
        {openSubtasks > 0 && (
          <Field.SetHint>{openSubtasks === 1 ? "1 subtask is still open." : `${openSubtasks} subtasks are still open.`}</Field.SetHint>
        )}
      </div>
    </Field.Set>
  );
}
