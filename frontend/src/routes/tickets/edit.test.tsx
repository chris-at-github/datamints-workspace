import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { Suggestion, TicketTexts } from "@/lib/ticket-texts";
import type { TicketDetails } from "@/lib/tickets";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader as loadProtected, ErrorBoundary } from "../protected/protected";
import TicketPage, { clientLoader as loadTicketPage } from "./ticket";

const PATH = "/tickets/helpdesk/103";

const ticket: TicketDetails = {
  type: "helpdesk",
  id: 103,
  number: "9103",
  title: "Login fails",
  stage: "New",
  group: "Support Alpha",
  odooUrl: "https://odoo.example.com/odoo/helpdesk.ticket/103",
  parent: null,
  subtasks: [],
  added: true,
  archived: false,
  released: false,
  favorite: false,
  rawText: null,
};

const texts: TicketTexts = {
  title: { text: "Login fails", hash: "title-1", losses: [] },
  description: { text: "The login fails since Monday", hash: "description-1", losses: [] },
  internalDescription: { text: "Low margin", hash: "internal-1", losses: [] },
};

const suggestion: Suggestion = {
  title: "Login fails",
  text: "The login fails since Sunday",
  base: texts,
  contradiction: "",
  feedback: "",
};

// Ben changed both descriptions meanwhile.
const changedTexts: TicketTexts = {
  ...texts,
  description: { text: "The login fails since Tuesday", hash: "description-2", losses: [] },
  internalDescription: { text: "Ben is on it", hash: "internal-2", losses: [] },
};

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /me", profile);
  api.answer(`GET ${PATH}`, ticket);
  api.answer(`GET ${PATH}/files`, []);
  api.answer(`GET ${PATH}/mcp-calls`, []);
  api.answer(`GET ${PATH}/conversation`, { messages: [], attachments: [], isTooLongForAi: false });
  api.answer(`GET ${PATH}/notes`, []);
  api.answer(`GET ${PATH}/customer-message`, { message: null });
  api.answer(`GET ${PATH}/revisions`, []);
  api.answer(`GET ${PATH}/texts`, texts);
  api.answer(`PATCH ${PATH}/texts`, undefined, 204);
  api.answer(`POST ${PATH}/suggestion`, suggestion);
});

function renderPage() {
  const Stub = createRoutesStub([
    {
      Component: Protected as never,
      loader: loadProtected,
      ErrorBoundary: ErrorBoundary as never,
      HydrateFallback: () => null,
      children: [
        { path: "/tickets/:type/:id", Component: TicketPage as never, loader: loadTicketPage as never },
      ],
    },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[PATH]} />
    </ToastProvider>,
  );
}

const changes = () => api.requests.filter(({ name }) => !name.startsWith("GET "));
const findDialog = async (name: string) => within(await screen.findByRole("dialog", { name }));
const click = (dialog: Awaited<ReturnType<typeof findDialog>>, name: string) => userEvent.click(dialog.getByRole("button", { name }));

async function openEdit({ text = "since sunday", internal = false, ai = true } = {}) {
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: "Edit …" }));
  const dialog = await findDialog("Edit");

  if (internal) {
    await userEvent.click(dialog.getByRole("radio", { name: "Internal description" }));
  }

  if (!ai) {
    await userEvent.click(dialog.getByRole("checkbox", { name: "Improve with AI" }));
  }

  if (text) {
    await userEvent.type(dialog.getByRole("textbox", { name: "Text" }), text);
  }

  return dialog;
}

it("shows what the customer will see before it is written", async () => {
  const dialog = await openEdit();
  await click(dialog, "Apply");

  const comparison = await findDialog("Save changes?");
  expect(comparison.getAllByRole("heading", { level: 3 }).map(({ textContent }) => textContent)).toEqual(["Description"]);
  expect(comparison.getByRole("insertion")).toHaveTextContent("Sunday");
  expect(changes()).toEqual([
    { name: `POST ${PATH}/suggestion`, body: { field: "description", text: "since sunday", instruction: "" } },
  ]);

  await click(comparison, "Save");

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes()[1]).toEqual({
    name: `PATCH ${PATH}/texts`,
    body: { description: { text: "The login fails since Sunday", hash: "description-1" }, acceptFormattingLoss: false },
  });
  await waitFor(() => expect(screen.getByRole("button", { name: "Edit …" })).toHaveFocus());
});

it("writes the internal description with one click and shows the hints of the AI", async () => {
  api.answer(`POST ${PATH}/suggestion`, { ...suggestion, text: "Low margin, 5 %", feedback: "Of what?" });
  const dialog = await openEdit({ internal: true });
  await click(dialog, "Apply");

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes()[1].body).toEqual({ internalDescription: { text: "Low margin, 5 %", hash: "internal-1" }, acceptFormattingLoss: false });

  expect(screen.getByText("Of what?")).toBeInTheDocument();
  await userEvent.click(screen.getByRole("button", { name: "Close the hint of the AI" }));
  expect(screen.queryByText("Of what?")).not.toBeInTheDocument();
});

it("compares a changed title even with the internal description", async () => {
  api.answer(`POST ${PATH}/suggestion`, { ...suggestion, title: "Login broken", text: "Low margin" });
  const dialog = await openEdit({ text: "", internal: true });
  expect(dialog.getByRole("button", { name: "Apply" })).toBeDisabled();
  await userEvent.type(dialog.getByRole("textbox", { name: "Instruction optional" }), "Rename it");
  await click(dialog, "Apply");

  const comparison = await findDialog("Save changes?");
  expect(comparison.getAllByRole("heading", { level: 3 }).map(({ textContent }) => textContent)).toEqual(["Title"]);
  await click(comparison, "Save");
  await screen.findByText("Saved in Odoo");
  expect(changes()[1].body).toEqual({ title: { text: "Login broken", hash: "title-1" }, acceptFormattingLoss: false });
});

it("appends the text without the AI, also to a newer version", async () => {
  const dialog = await openEdit({ text: "Since Sunday", ai: false });
  expect(dialog.getByRole("textbox", { name: /Instruction/ })).toBeDisabled();
  await click(dialog, "Apply");

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes()).toEqual([
    {
      name: `PATCH ${PATH}/texts`,
      body: { description: { text: "The login fails since Monday\n\nSince Sunday", hash: "description-1" }, acceptFormattingLoss: false },
    },
  ]);
});

it("keeps the text if Odoo changes while it is appended again and again", async () => {
  api.fail(`PATCH ${PATH}/texts`, 409, "ticket_changed");
  const dialog = await openEdit({ text: "Since Sunday", ai: false });
  await click(dialog, "Apply");

  expect(await dialog.findByText("The ticket was changed in Odoo meanwhile.")).toBeInTheDocument();
  expect(changes()).toHaveLength(3);
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("Since Sunday");
});

it("names formatting that gets lost and sends the consent", async () => {
  api.answer(`GET ${PATH}/texts`, { ...texts, internalDescription: { ...texts.internalDescription, losses: ["color", "underline"] } });
  const dialog = await openEdit({ internal: true, ai: false });
  await click(dialog, "Apply");

  const comparison = await findDialog("Save changes?");
  expect(comparison.getByText("Lost formatting: colors, underlined text.")).toBeInTheDocument();
  await click(comparison, "Save");
  await screen.findByText("Saved in Odoo");
  expect(changes()[0].body).toMatchObject({ acceptFormattingLoss: true });
});

it("writes nothing with a contradiction until the author decides", async () => {
  api.answer(`POST ${PATH}/suggestion`, { ...suggestion, contradiction: "The customer says Tuesday." });
  const dialog = await openEdit();
  await click(dialog, "Apply");

  expect(await dialog.findByText("The customer says Tuesday.")).toBeInTheDocument();
  expect(dialog.getByRole("insertion")).toHaveTextContent("Sunday");
  await click(dialog, "Back");
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("since sunday");

  // The same answer again, without another run.
  await click(dialog, "Apply");
  await click(dialog, "Apply anyway");

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes().map(({ name }) => name)).toEqual([`POST ${PATH}/suggestion`, `PATCH ${PATH}/texts`]);
});

it("keeps the text if the AI fails, and does not ask it again if only Odoo fails", async () => {
  api.fail(`POST ${PATH}/suggestion`, 503, "ai_unavailable");
  const dialog = await openEdit({ internal: true });
  await click(dialog, "Apply");
  expect(await dialog.findByText("The AI does not respond. Try again in a moment.")).toBeInTheDocument();
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("since sunday");

  api.answer(`POST ${PATH}/suggestion`, suggestion);
  api.fail(`PATCH ${PATH}/texts`, 503, "odoo_unavailable");
  await click(dialog, "Apply");
  await waitFor(() => expect(changes()).toHaveLength(3));
  await waitFor(() => expect(dialog.queryByText(/The AI does not respond/)).not.toBeInTheDocument());
  await dialog.findByRole("alert");

  api.answer(`PATCH ${PATH}/texts`, undefined, 204);
  await click(dialog, "Apply");
  await screen.findByText("Saved in Odoo");
  expect(changes().filter(({ name }) => name.endsWith("/suggestion"))).toHaveLength(2);
});

it("overwrites a change made in Odoo only after showing it", async () => {
  const dialog = await openEdit();
  await click(dialog, "Apply");
  api.fail(`PATCH ${PATH}/texts`, 409, "ticket_changed");
  api.answer(`GET ${PATH}/texts`, changedTexts);
  await click(await findDialog("Save changes?"), "Save");

  const conflict = await findDialog("Changed in Odoo");
  expect(conflict.getAllByRole("mark").map(({ textContent }) => textContent)).toEqual(["Tuesday", "Sunday"]);
  api.answer(`PATCH ${PATH}/texts`, undefined, 204);
  await click(conflict, "Overwrite");

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes().at(-1)?.body).toMatchObject({ description: { hash: "description-2" } });
});

it("works the text into the newer version", async () => {
  const dialog = await openEdit();
  await click(dialog, "Apply");
  api.fail(`PATCH ${PATH}/texts`, 409, "ticket_changed");
  api.answer(`GET ${PATH}/texts`, changedTexts);
  await click(await findDialog("Save changes?"), "Save");

  api.answer(`POST ${PATH}/suggestion`, { ...suggestion, text: "Since Tuesday and Sunday", base: changedTexts });
  api.answer(`PATCH ${PATH}/texts`, undefined, 204);
  await click(await findDialog("Changed in Odoo"), "Start again");
  await click(await findDialog("Save changes?"), "Save");

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes().at(-1)?.body).toMatchObject({ description: { text: "Since Tuesday and Sunday", hash: "description-2" } });
});

it("undoes a change with the version it left in Odoo", async () => {
  const dialog = await openEdit({ internal: true });
  api.answer(`GET ${PATH}/revisions`, [
    { id: 7, createdAt: "2026-12-01T09:00:00+01:00", texts: [{ field: "internalDescription", text: "Low margin", writtenHash: "internal-9" }] },
  ]);
  api.answer(`POST ${PATH}/revisions/7/restoration`, undefined, 204);
  await click(dialog, "Apply");
  await userEvent.click(await screen.findByRole("button", { name: "Undo" }));

  expect(await screen.findByText("Change undone")).toBeInTheDocument();
  expect(changes().at(-1)).toEqual({ name: `POST ${PATH}/revisions/7/restoration`, body: { internalDescription: "internal-9" } });
});

it("says if there is nothing to change", async () => {
  api.answer(`POST ${PATH}/suggestion`, { ...suggestion, text: "The login fails since Monday", feedback: "Already there." });
  const dialog = await openEdit();
  await click(dialog, "Apply");

  expect(await dialog.findByText("Nothing to change. Already there.")).toBeInTheDocument();
  expect(changes()).toHaveLength(1);
});

it("says if the AI does not get the whole conversation", async () => {
  api.answer(`GET ${PATH}/conversation`, { messages: [], attachments: [], isTooLongForAi: true });
  const dialog = await openEdit({ text: "" });

  expect(await dialog.findByText(/does not get the oldest messages/)).toBeInTheDocument();
});

it("asks before a started text is discarded", async () => {
  await openEdit();
  await userEvent.keyboard("{Escape}");
  const question = within(await screen.findByRole("alertdialog", { name: "Discard your changes?" }));
  await userEvent.click(question.getByRole("button", { name: "Discard" }));

  await waitFor(() => expect(screen.queryByRole("dialog", { name: "Edit" })).not.toBeInTheDocument());
  expect(changes()).toEqual([]);
});

it.each([{ added: false }, { archived: true }])("offers no editing for a ticket with %o", async (state) => {
  api.answer(`GET ${PATH}`, { ...ticket, ...state });
  renderPage();

  expect(await screen.findByRole("heading", { level: 1, name: "Login fails" })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Edit …" })).not.toBeInTheDocument();
});

it("restores the texts from before a change", async () => {
  api.answer(`GET ${PATH}/revisions`, [
    {
      id: 7,
      createdAt: "2026-12-01T09:00:00+01:00",
      texts: [{ field: "description", text: "The login fails since Sunday", writtenHash: "description-0" }],
    },
  ]);
  api.fail(`POST ${PATH}/revisions/7/restoration`, 409, "ticket_changed");
  renderPage();

  await userEvent.click(await screen.findByRole("button", { name: /^Restore Description, .*09:00 …$/ }));
  const dialog = await findDialog("Restore the previous texts?");
  expect(await dialog.findByRole("insertion")).toHaveTextContent("Sunday");
  expect(dialog.getByText(/Changed in Odoo since your change/)).toBeInTheDocument();

  // Shows the newer version first.
  api.answer(`GET ${PATH}/texts`, changedTexts);
  await userEvent.click(dialog.getByRole("button", { name: "Restore" }));
  await waitFor(() => expect(dialog.getByRole("deletion")).toHaveTextContent("Tuesday"));

  api.answer(`POST ${PATH}/revisions/7/restoration`, undefined, 204);
  api.answer(`GET ${PATH}/revisions`, []);
  await userEvent.click(dialog.getByRole("button", { name: "Restore" }));

  expect(await screen.findByText("Restored")).toBeInTheDocument();
  await waitFor(() => expect(screen.queryByRole("heading", { name: /Recent changes/ })).not.toBeInTheDocument());
  expect(changes().map(({ body }) => body)).toEqual([{ description: "description-1" }, { description: "description-2" }]);
});
