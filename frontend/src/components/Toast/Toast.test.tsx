import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { ToastProvider, useToast } from "./Toast";

function ArchiveButton({ onUndo }: { onUndo: () => void }) {
  const { showToast } = useToast();

  return (
    <button type="button" onClick={() => showToast({ title: "Archived", action: { children: "Undo", onClick: onUndo } })}>
      Archive
    </button>
  );
}

it("shows a toast whose action can be used", async () => {
  const user = userEvent.setup();
  const onUndo = vi.fn();
  render(
    <ToastProvider>
      <ArchiveButton onUndo={onUndo} />
    </ToastProvider>,
  );

  await user.click(screen.getByRole("button", { name: "Archive" }));
  expect((await screen.findAllByText("Archived")).length).toBeGreaterThan(0);
  await user.click(screen.getByText("Undo"));

  expect(onUndo).toHaveBeenCalledOnce();
});
