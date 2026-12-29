import { type KeyboardEvent, useEffect, useRef } from "react";

// Marks the input of a view: the dialog starts there, ↑ from the first option goes back there.
const START_SELECTOR = "[data-autofocus]";
// Marks the buttons of the options, so the arrow keys move between them.
export const OPTION_ATTRIBUTE = { "data-finder-option": "" };
const OPTION_SELECTOR = "[data-finder-option]";

export function findStartInput(container: HTMLElement | null): HTMLElement | null {
  return container?.querySelector<HTMLElement>(START_SELECTOR) ?? null;
}

// Ref for the input of a view: it gets the focus when the view appears.
export function useStartFocus() {
  const ref = useRef<HTMLInputElement>(null);

  useEffect(() => {
    ref.current?.focus();
  }, []);

  return ref;
}

// Enter in the input picks the first option; ↓ and ↑ move between the input and the options.
export function handleOptionKeys(event: KeyboardEvent<HTMLElement>) {
  const target = event.target as HTMLElement;
  const isStart = target.matches(START_SELECTOR);
  const options = [...event.currentTarget.querySelectorAll<HTMLElement>(OPTION_SELECTOR)];

  if (event.key === "Enter" && isStart) {
    event.preventDefault();
    options[0]?.click();

    return;
  }

  const index = options.indexOf(target);

  if ((event.key !== "ArrowDown" && event.key !== "ArrowUp") || (index < 0 && !isStart)) {
    return;
  }

  const next = index + (event.key === "ArrowDown" ? 1 : -1);

  if (next === -1) {
    event.preventDefault();
    findStartInput(event.currentTarget)?.focus();
  } else if (next >= 0) {
    event.preventDefault();
    options[Math.min(next, options.length - 1)]?.focus();
  }
}
