import { createEvent, fireEvent, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { FileUpload } from "./FileUpload";

const file = new File(["Some notes"], "notes.txt", { type: "text/plain" });
const dataTransfer = { types: ["Files"], files: [file] };

function renderUpload(props = {}) {
  const onSelect = vi.fn();
  render(
    <>
      <p>Elsewhere</p>
      <FileUpload onSelect={onSelect} {...props} />
    </>,
  );

  return onSelect;
}

it("passes on the chosen files, also the same one again", async () => {
  const onSelect = renderUpload();
  const input = screen.getByLabelText("Files");

  await userEvent.upload(input, file);
  await userEvent.upload(input, file);

  expect(onSelect.mock.calls).toEqual([[[file]], [[file]]]);
});

it("opens the file dialog with the keyboard", async () => {
  renderUpload();
  const click = vi.spyOn(HTMLInputElement.prototype, "click").mockImplementation(() => undefined);

  await userEvent.tab();
  expect(screen.getByRole("button", { name: "Add files" })).toHaveFocus();
  await userEvent.keyboard("{Enter}");

  expect(click).toHaveBeenCalledOnce();
  click.mockRestore();
});

it("takes dropped files", () => {
  const onSelect = renderUpload();
  fireEvent.drop(screen.getByText("or drop them here"), { dataTransfer });
  expect(onSelect).toHaveBeenCalledExactlyOnceWith([file]);
});

it("ignores files while it is loading", () => {
  const onSelect = renderUpload({ isLoading: true });
  fireEvent.drop(screen.getByText("or drop them here"), { dataTransfer });
  expect(onSelect).not.toHaveBeenCalled();
});

it("keeps the page when a file lands next to the area", () => {
  const onSelect = renderUpload();
  const target = screen.getByText("Elsewhere");
  const drop = createEvent.drop(target, { dataTransfer });

  fireEvent(target, drop);

  expect(drop.defaultPrevented).toBe(true);
  expect(onSelect).not.toHaveBeenCalled();
});
