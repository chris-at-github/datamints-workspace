import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { AlertDialog } from "@/components/AlertDialog";
import { Button } from "@/components/Button";
import { Dialog } from ".";

it("opens and closes with the keyboard and returns the focus to the trigger", async () => {
  const user = userEvent.setup();
  render(
    <Dialog>
      <Dialog.Trigger render={<Button />}>Open</Dialog.Trigger>
      <Dialog.Popup>
        <Dialog.Header>
          <Dialog.Title>Send the message?</Dialog.Title>
          <Dialog.Close />
        </Dialog.Header>
      </Dialog.Popup>
    </Dialog>,
  );
  const trigger = screen.getByRole("button", { name: "Open" });

  await user.tab();
  expect(trigger).toHaveFocus();
  await user.keyboard("{Enter}");

  const dialog = await screen.findByRole("dialog", { name: "Send the message?" });
  await waitFor(() => expect(dialog).toContainElement(document.activeElement as HTMLElement));

  await user.keyboard("{Escape}");

  await waitFor(() => expect(screen.queryByRole("dialog")).not.toBeInTheDocument());
  await waitFor(() => expect(trigger).toHaveFocus());
});

it("confirms a question of an AlertDialog and closes it", async () => {
  const user = userEvent.setup();
  const onConfirm = vi.fn();
  render(
    <AlertDialog>
      <AlertDialog.Trigger>Discard</AlertDialog.Trigger>
      <AlertDialog.Popup>
        <AlertDialog.Header>
          <AlertDialog.Title>Discard the draft?</AlertDialog.Title>
          <AlertDialog.Close />
        </AlertDialog.Header>
        <AlertDialog.Footer>
          <AlertDialog.Close onClick={onConfirm}>Confirm</AlertDialog.Close>
        </AlertDialog.Footer>
      </AlertDialog.Popup>
    </AlertDialog>,
  );

  await user.click(screen.getByRole("button", { name: "Discard" }));
  expect(await screen.findByRole("alertdialog", { name: "Discard the draft?" })).toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "Confirm" }));

  expect(onConfirm).toHaveBeenCalledOnce();
  await waitFor(() => expect(screen.queryByRole("alertdialog")).not.toBeInTheDocument());
});
