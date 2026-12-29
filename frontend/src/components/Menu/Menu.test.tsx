import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { Button } from "@/components/Button";
import { Menu } from ".";

function renderMenu(onArchive = vi.fn()) {
  render(
    <Menu>
      <Menu.Trigger render={<Button />}>More</Menu.Trigger>
      <Menu.Popup>
        <Menu.Item>Rename</Menu.Item>
        <Menu.Item onClick={onArchive}>Archive</Menu.Item>
      </Menu.Popup>
    </Menu>,
  );

  return screen.getByRole("button", { name: "More" });
}

it("chooses an entry with the arrow keys and Enter", async () => {
  const user = userEvent.setup();
  const onArchive = vi.fn();
  renderMenu(onArchive);

  await user.tab();
  await user.keyboard("{Enter}");
  await waitFor(() => expect(screen.getByRole("menuitem", { name: "Rename" })).toHaveFocus());
  await user.keyboard("{ArrowDown}");
  await waitFor(() => expect(screen.getByRole("menuitem", { name: "Archive" })).toHaveFocus());
  await user.keyboard("{Enter}");

  expect(onArchive).toHaveBeenCalledOnce();
  await waitFor(() => expect(screen.queryByRole("menu")).not.toBeInTheDocument());
});

it("closes with Escape and returns the focus to the trigger", async () => {
  const user = userEvent.setup();
  const trigger = renderMenu();

  await user.tab();
  await user.keyboard("{Enter}");
  await screen.findByRole("menu");
  await user.keyboard("{Escape}");

  await waitFor(() => expect(screen.queryByRole("menu")).not.toBeInTheDocument());
  await waitFor(() => expect(trigger).toHaveFocus());
});
