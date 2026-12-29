import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { Checkbox, CheckboxField } from "./Checkbox";

it("reports the new state when its label is clicked", async () => {
  const onCheckedChange = vi.fn();
  render(<CheckboxField onCheckedChange={onCheckedChange}>Attach the file</CheckboxField>);

  await userEvent.click(screen.getByText("Attach the file"));

  expect(onCheckedChange).toHaveBeenCalledWith(true);
});

it("follows the mixed state", () => {
  const { rerender } = render(<Checkbox aria-label="Select all" indeterminate />);
  expect(screen.getByRole("checkbox")).toBePartiallyChecked();

  rerender(<Checkbox aria-label="Select all" />);
  expect(screen.getByRole("checkbox")).not.toBePartiallyChecked();
});
