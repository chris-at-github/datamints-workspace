import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { Segmented } from "./Segmented";

const OPTIONS = [
  { value: "edit", label: "Edit" },
  { value: "preview", label: "Preview" },
];

it("reports the chosen option", async () => {
  const onValueChange = vi.fn();
  render(<Segmented options={OPTIONS} defaultValue="edit" onValueChange={onValueChange} aria-label="Mode" />);

  expect(screen.getByRole("radio", { name: "Edit" })).toBeChecked();
  await userEvent.click(screen.getByText("Preview"));

  expect(onValueChange).toHaveBeenCalledWith("preview");
  expect(screen.getByRole("radio", { name: "Preview" })).toBeChecked();
});

it("keeps two groups on a page apart", async () => {
  render(
    <>
      <Segmented options={OPTIONS} defaultValue="edit" aria-label="First" />
      <Segmented options={OPTIONS} defaultValue="edit" aria-label="Second" />
    </>,
  );

  await userEvent.click(screen.getAllByText("Preview")[0]);

  expect(screen.getAllByRole("radio", { name: "Edit" })[1]).toBeChecked();
});
