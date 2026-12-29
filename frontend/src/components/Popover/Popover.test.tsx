import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it } from "vitest";
import { Button } from "@/components/Button";
import { Popover } from ".";

it("opens with the keyboard, closes with Escape and returns the focus to the trigger", async () => {
  const user = userEvent.setup();
  render(
    <Popover>
      <Popover.Trigger render={<Button />}>Note</Popover.Trigger>
      <Popover.Popup>
        <input aria-label="Internal note" />
      </Popover.Popup>
    </Popover>,
  );

  await user.tab();
  await user.keyboard("{Enter}");
  await waitFor(() => expect(screen.getByRole("textbox", { name: "Internal note" })).toHaveFocus());
  await user.keyboard("{Escape}");

  await waitFor(() => expect(screen.queryByRole("dialog")).not.toBeInTheDocument());
  await waitFor(() => expect(screen.getByRole("button", { name: "Note" })).toHaveFocus());
});
