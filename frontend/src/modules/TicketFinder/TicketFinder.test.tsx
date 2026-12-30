import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import { Dialog } from "@/components/Dialog";
import type { TicketRow } from "@/lib/tickets";
import { createFakeApi } from "@/test/fake-api";
import { TicketFinder, type TicketFinderProps } from "./TicketFinder";

const ticket = (values: Partial<TicketRow>): TicketRow => ({
  type: "helpdesk",
  id: 7001,
  number: "5218",
  title: "Excel export fails",
  stage: "In progress",
  group: "Support",
  favorite: false,
  added: false,
  ...values,
});

const helpdeskTicket = ticket({});
const task = ticket({ type: "project", id: 8797, number: "8797", title: "Relaunch", group: "Website" });
const website = { type: "project", id: 12, name: "Website", customer: "Example Ltd", pinned: false };

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  window.localStorage.clear();
  api = createFakeApi();
  api.answer("GET /ticket-finder/favorites", [helpdeskTicket, task]);
});

async function openFinder(props: Partial<TicketFinderProps> = {}) {
  const onPick = vi.fn();
  render(
    <Dialog>
      <Dialog.Trigger render={<button type="button" />}>Open</Dialog.Trigger>
      <TicketFinder title="Add ticket" onPick={onPick} {...props} />
    </Dialog>,
  );
  await userEvent.click(screen.getByRole("button", { name: "Open" }));
  await screen.findByRole("dialog", { name: "Add ticket" });

  return { onPick };
}

const openView = (name: string) => userEvent.click(screen.getByRole("button", { name }));

it("starts in the filter and picks a ticket by keyboard", async () => {
  const { onPick } = await openFinder();
  await screen.findByRole("button", { name: /Relaunch/ });
  const filter = screen.getByRole("searchbox", { name: "Filter by number or title" });
  expect(filter).toHaveFocus();

  await userEvent.keyboard("{ArrowDown}{ArrowDown}");
  expect(screen.getByRole("button", { name: /Relaunch/ })).toHaveFocus();
  await userEvent.keyboard("{ArrowUp}{ArrowUp}");
  expect(filter).toHaveFocus();

  await userEvent.keyboard("relau{Enter}");
  expect(onPick).toHaveBeenCalledExactlyOnceWith(task);
});

it("finds both types by number after typing #", async () => {
  api.answer("GET /ticket-finder/number/8797", [ticket({ number: "8797" }), task]);
  await openFinder();
  await userEvent.keyboard("#");

  const input = await screen.findByRole("textbox", { name: "Number" });
  await waitFor(() => expect(input).toHaveFocus());
  await userEvent.keyboard("O-08797");

  expect(input).toHaveValue("8797");
  expect(await screen.findByRole("button", { name: /Excel export fails/ })).toBeInTheDocument();
  expect(screen.getByRole("button", { name: /Relaunch/ })).toBeInTheDocument();
});

it("says that a number does not exist", async () => {
  api.answer("GET /ticket-finder/number/99", []);
  await openFinder();
  await openView("Enter number");
  await userEvent.type(screen.getByRole("textbox", { name: "Number" }), "99");

  expect(await screen.findByText("No ticket 99 found.")).toBeInTheDocument();
});

it("leads over a project to all its open tickets", async () => {
  api.answer("GET /ticket-finder/groups/project", { pinned: [], recent: [] });
  api.answer("GET /ticket-finder/groups/project/search?query=web%20%26", { groups: [website], total: 20 });
  api.answer("GET /ticket-finder/groups/project/12/tickets?onlyAssigned=1", { group: website, tickets: [] });
  api.answer("GET /ticket-finder/groups/project/12/tickets?onlyAssigned=0", { group: website, tickets: [task] });
  const { onPick } = await openFinder();
  await openView("Projects");
  expect(await screen.findByText("Nothing used recently.")).toBeInTheDocument();

  await userEvent.type(screen.getByRole("searchbox"), "web &");
  await userEvent.click(await screen.findByRole("button", { name: /^Website/ }));
  expect(await screen.findByText("Nothing assigned to you here.")).toBeInTheDocument();
  await userEvent.click(screen.getByRole("radio", { name: "All open" }));
  await userEvent.click(await screen.findByRole("button", { name: /Relaunch/ }));

  expect(onPick).toHaveBeenCalledExactlyOnceWith(task);
});

it("pins a project", async () => {
  api.answer("GET /ticket-finder/groups/project", { pinned: [], recent: [website] });
  api.answer("PUT /ticket-finder/groups/project/12/pin", undefined, 204);
  await openFinder();
  await openView("Projects");
  const pin = await screen.findByRole("button", { name: "Pin Website" });
  expect(pin).toHaveAttribute("aria-pressed", "false");

  api.answer("GET /ticket-finder/groups/project", { pinned: [{ ...website, pinned: true }], recent: [] });
  await userEvent.click(pin);

  expect(await screen.findByText("Pinned")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Pin Website" })).toHaveAttribute("aria-pressed", "true");
});

it("adds a ticket and marks a favorite without closing", async () => {
  api.answer("PUT /tickets/helpdesk/7001/entry", undefined, 204);
  api.answer("PUT /ticket-finder/favorites/helpdesk/7001", undefined, 204);
  const onAdded = vi.fn();
  await openFinder({ onAdded });
  await userEvent.click(await screen.findByRole("button", { name: "Add HD 5218" }));

  const added = await screen.findByRole("button", { name: "HD 5218 is in your list" });
  expect(added).toHaveAttribute("aria-disabled", "true");
  expect(onAdded).toHaveBeenCalledExactlyOnceWith(helpdeskTicket);

  await userEvent.click(screen.getByRole("button", { name: "Favorite HD 5218" }));
  await waitFor(() =>
    expect(screen.getByRole("button", { name: "Favorite HD 5218" })).toHaveAttribute("aria-pressed", "true"),
  );
  expect(screen.getByRole("button", { name: "HD 5218 is in your list" })).toBeInTheDocument();
});

it("releases added tickets for Claude unless switched off", async () => {
  api.answer("PUT /tickets/helpdesk/7001/entry", undefined, 204);
  api.answer("PUT /tickets/project/8797/entry", undefined, 204);
  await openFinder({ onAdded: vi.fn() });
  await userEvent.click(await screen.findByRole("button", { name: "Add HD 5218" }));
  await userEvent.click(screen.getByRole("checkbox", { name: "Release for Claude" }));
  await userEvent.click(screen.getByRole("button", { name: /^Add .*8797$/ }));

  await waitFor(() =>
    expect(api.requests).toContainEqual({ name: "PUT /tickets/project/8797/entry", body: { released: false } }),
  );
  expect(api.requests).toContainEqual({ name: "PUT /tickets/helpdesk/7001/entry", body: { released: true } });
});

it("only picks without a list to add to", async () => {
  await openFinder();

  expect(await screen.findByRole("button", { name: /Relaunch/ })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Add HD 5218" })).not.toBeInTheDocument();
});

it("keeps the ticket unchanged when adding fails", async () => {
  api.fail("PUT /tickets/helpdesk/7001/entry", 503, "odoo_unreachable");
  const onAdded = vi.fn();
  await openFinder({ onAdded });
  await userEvent.click(await screen.findByRole("button", { name: "Add HD 5218" }));

  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo does not respond.");
  expect(screen.getByRole("button", { name: "Add HD 5218" })).toBeInTheDocument();
  expect(onAdded).not.toHaveBeenCalled();
});

it.each([
  ["odoo_key_missing", "Your Odoo API key is missing."],
  ["odoo_key_rejected", "Odoo no longer accepts your API key."],
  ["odoo_unreachable", "Odoo does not respond."],
])("explains the error %s", async (code, message) => {
  api.fail("GET /ticket-finder/recently-worked", 422, code);
  await openFinder();
  await openView("Recently worked");

  expect(await screen.findByRole("alert")).toHaveTextContent(message);
});

it("opens with the last used view", async () => {
  api.answer("GET /ticket-finder/recently-worked", [task]);
  window.localStorage.setItem("ticket-finder:view", "recently-worked");
  await openFinder();

  const dialog = within(screen.getByRole("dialog"));
  expect(await dialog.findByRole("heading", { name: "Recently worked" })).toBeInTheDocument();
  expect(dialog.getByRole("button", { name: "Recently worked" })).toHaveAttribute("aria-current", "true");
});
