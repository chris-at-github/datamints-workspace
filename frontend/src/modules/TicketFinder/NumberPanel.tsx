import { useState } from "react";
import { Field } from "@/components/Field";
import { PickerHeading } from "@/components/Picker/Picker";
import { useLoad } from "@/lib/use-load";
import { findByNumber } from "./api";
import { useStartFocus } from "./finder-focus";
import { type TicketOptionActions, TicketOptions } from "./TicketOptions";

const SEARCH_DELAY = 300;
// The API takes no longer numbers.
const MAX_DIGITS = 9;

// Takes over a number with prefix, e.g. "O-8797"; ids have no leading zeros.
const toNumber = (input: string) => input.replace(/\D/g, "").replace(/^0+/, "").slice(0, MAX_DIGITS);

// A helpdesk ticket and a project task can have the same number, both are found.
export function NumberPanel({ actions }: { actions: TicketOptionActions }) {
  const inputRef = useStartFocus();
  const [number, setNumber] = useState("");
  const tickets = useLoad(number || null, () => findByNumber(number), SEARCH_DELAY);

  return (
    <>
      <PickerHeading>Enter a number</PickerHeading>
      <Field isNarrow>
        <Field.Label>Number</Field.Label>
        <Field.Control
          ref={inputRef}
          inputMode="numeric"
          autoComplete="off"
          value={number}
          onValueChange={(value) => setNumber(toNumber(value))}
          data-autofocus
        />
      </Field>
      {/* Announced by screen readers when the search is done. */}
      <div aria-live="polite">
        {number && <TicketOptions tickets={tickets} emptyText={`No ticket ${number} found.`} actions={actions} />}
      </div>
    </>
  );
}
