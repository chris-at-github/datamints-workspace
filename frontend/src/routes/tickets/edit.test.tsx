import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { TicketTexts } from "@/lib/ticket-texts";
import type { TicketDetails } from "@/lib/tickets";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader as loadProtected, ErrorBoundary } from "../protected/protected";
import EditTicketPage, { clientLoader as loadEditPage } from "./edit";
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
  favorite: false,
  rawText: null,
};

const texts: TicketTexts = {
  title: { text: "Login fails", hash: "title-1", losses: [] },
  description: { text: "The login fails since Monday", hash: "description-1", losses: [] },
  internalDescription: { text: "", hash: "internal-1", losses: [] },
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
  api.answer(`GET ${PATH}/conversation`, { messages: [], attachments: [] });
  api.answer(`GET ${PATH}/revisions`, []);
  api.answer(`GET ${PATH}/texts`, texts);
  api.answer(`PATCH ${PATH}/texts`, undefined, 204);
});

function renderPage(path = `${PATH}/edit`) {
  const Stub = createRoutesStub([
    {
      Component: Protected as never,
      loader: loadProtected,
      ErrorBoundary: ErrorBoundary as never,
      HydrateFallback: () => null,
      children: [
        { path: "/tickets/:type/:id", Component: TicketPage as never, loader: loadTicketPage as never },
        { path: "/tickets/:type/:id/edit", Component: EditTicketPage as never, loader: loadEditPage as never },
      ],
    },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[path]} />
    </ToastProvider>,
  );
}

const changes = () => api.requests.filter(({ name }) => !name.startsWith("GET "));
const findDescription = () => screen.findByRole("textbox", { name: "Description" });
const findDialog = async (name: string) => within(await screen.findByRole("dialog", { name }));

async function changeDescription(text: string) {
  const description = await findDescription();
  await userEvent.clear(description);
  await userEvent.type(description, text);
}

// Saves a change of the description that Ben has changed, too.
async function runIntoConflict() {
  renderPage();
  await changeDescription("The login fails since Sunday");
  await userEvent.click(screen.getByRole("button", { name: "Save …" }));
  api.fail(`PATCH ${PATH}/texts`, 409, "ticket_changed");
  api.answer(`GET ${PATH}/texts`, changedTexts);
  await userEvent.click((await findDialog("Save changes?")).getByRole("button", { name: "Save" }));

  return findDialog("Changed in Odoo");
}

it("saves only the changed texts after a comparison", async () => {
  renderPage();
  await changeDescription("The login fails since Sunday");
  await userEvent.click(screen.getByRole("button", { name: "Save …" }));

  const dialog = await findDialog("Save changes?");
  expect(dialog.getAllByRole("heading", { level: 3 }).map(({ textContent }) => textContent)).toEqual(["Description"]);
  expect(dialog.getByRole("deletion")).toHaveTextContent("Monday");
  expect(dialog.getByRole("insertion")).toHaveTextContent("Sunday");
  expect(changes()).toEqual([]);

  await userEvent.click(dialog.getByRole("button", { name: "Save" }));

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(await screen.findByRole("link", { name: "Edit" })).toBeInTheDocument();
  expect(changes()).toEqual([
    {
      name: `PATCH ${PATH}/texts`,
      body: { description: { text: "The login fails since Sunday", hash: "description-1" }, acceptFormattingLoss: false },
    },
  ]);
});

it("saves nothing without a change or a title", async () => {
  renderPage();
  const description = await findDescription();
  const save = screen.getByRole("button", { name: "Save …" });
  expect(save).toBeDisabled();

  await userEvent.type(description, " ");
  expect(save).toBeDisabled();

  await userEvent.clear(screen.getByRole("textbox", { name: "Title" }));
  expect(save).toBeDisabled();
  expect(screen.getByText("Title missing")).toBeInTheDocument();
});

it("names formatting that gets lost and sends the consent", async () => {
  api.answer(`GET ${PATH}/texts`, { ...texts, description: { ...texts.description, losses: ["color", "underline"] } });
  renderPage();
  await changeDescription("New");
  await userEvent.click(screen.getByRole("button", { name: "Save …" }));

  const dialog = await findDialog("Save changes?");
  expect(dialog.getByText("Lost formatting: colors, underlined text.")).toBeInTheDocument();

  await userEvent.click(dialog.getByRole("button", { name: "Save" }));
  await waitFor(() => expect(changes()).toHaveLength(1));
  expect(changes()[0].body).toMatchObject({ acceptFormattingLoss: true });
});

it("keeps the texts if saving fails", async () => {
  api.fail(`PATCH ${PATH}/texts`, 503, "odoo_unavailable");
  renderPage();
  await changeDescription("New");
  await userEvent.click(screen.getByRole("button", { name: "Save …" }));
  const dialog = await findDialog("Save changes?");
  await userEvent.click(dialog.getByRole("button", { name: "Save" }));

  expect(await dialog.findByRole("alert")).toBeInTheDocument();
  await userEvent.click(dialog.getByRole("button", { name: "Close" }));
  expect(await findDescription()).toHaveValue("New");
});

it("overwrites a change made in Odoo, and asks again after another one", async () => {
  const dialog = await runIntoConflict();
  expect(dialog.getAllByRole("heading", { level: 3 }).map(({ textContent }) => textContent)).toEqual(["Description"]);
  expect(dialog.getAllByRole("mark").map(({ textContent }) => textContent)).toEqual(["Tuesday", "Sunday"]);
  expect(dialog.queryByText(/changed again/)).not.toBeInTheDocument();

  api.answer(`GET ${PATH}/texts`, {
    ...changedTexts,
    description: { text: "The login fails since Friday", hash: "description-3", losses: [] },
  });
  await userEvent.click(dialog.getByRole("button", { name: "Overwrite" }));
  expect(await dialog.findByText(/changed again/)).toBeInTheDocument();
  expect(dialog.getAllByRole("mark")[0]).toHaveTextContent("Friday");

  api.answer(`PATCH ${PATH}/texts`, undefined, 204);
  await userEvent.click(dialog.getByRole("button", { name: "Overwrite" }));
  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();

  // The internal description was only changed by Ben, so it is never sent.
  expect(changes().map(({ body }) => body)).toEqual(
    ["description-1", "description-2", "description-3"].map((hash) => ({
      description: { text: "The login fails since Sunday", hash },
      acceptFormattingLoss: false,
    })),
  );
});

it("reloads only the fields of the conflict", async () => {
  renderPage();
  const title = await screen.findByRole("textbox", { name: "Title" });
  await userEvent.type(title, " again");
  await changeDescription("Mine");
  api.fail(`PATCH ${PATH}/texts`, 409, "ticket_changed");
  api.answer(`GET ${PATH}/texts`, changedTexts);
  await userEvent.click(screen.getByRole("button", { name: "Save …" }));
  await userEvent.click((await findDialog("Save changes?")).getByRole("button", { name: "Save" }));
  await userEvent.click((await findDialog("Changed in Odoo")).getByRole("button", { name: "Reload" }));

  expect(await findDescription()).toHaveValue("The login fails since Tuesday");
  expect(screen.getByRole("textbox", { name: "Title" })).toHaveValue("Login fails again");
  expect(screen.getByRole("textbox", { name: "Internal description" })).toHaveValue("Ben is on it");
});

it("keeps the own texts if a conflict is cancelled", async () => {
  const dialog = await runIntoConflict();
  await userEvent.click(dialog.getByRole("button", { name: "Cancel" }));

  expect(await findDescription()).toHaveValue("The login fails since Sunday");
  expect(changes()).toHaveLength(1);
});

it("is done if Odoo already has the own texts", async () => {
  renderPage();
  await changeDescription("The login fails since Tuesday");
  await userEvent.click(screen.getByRole("button", { name: "Save …" }));
  api.fail(`PATCH ${PATH}/texts`, 409, "ticket_changed");
  api.answer(`GET ${PATH}/texts`, changedTexts);
  await userEvent.click((await findDialog("Save changes?")).getByRole("button", { name: "Save" }));

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
});

it("lets the AI change the texts and undoes it", async () => {
  api.answer(`POST ${PATH}/suggestion`, {
    texts: { title: "Login fails", description: "From the AI", internalDescription: "Internal from the AI" },
    feedback: "Since when?",
  });
  renderPage();
  const description = await findDescription();
  expect(screen.getByRole("button", { name: "Refine" })).toBeDisabled();
  expect(screen.getByRole("checkbox", { name: "Include conversation" })).not.toBeChecked();

  await userEvent.type(screen.getByRole("textbox", { name: "Instruction" }), "Shorter");
  await userEvent.click(screen.getByRole("button", { name: "Refine" }));
  expect(await screen.findByText("Since when?")).toBeInTheDocument();
  expect(description).toHaveValue("From the AI");
  expect(changes()).toEqual([
    {
      name: `POST ${PATH}/suggestion`,
      body: {
        title: "Login fails",
        description: "The login fails since Monday",
        internalDescription: "",
        instruction: "Shorter",
        includeConversation: false,
      },
    },
  ]);

  // Asks, because the undo would discard the change made by hand.
  await userEvent.type(description, "!");
  await userEvent.click(screen.getByRole("button", { name: "Undo AI change" }));
  const question = within(await screen.findByRole("alertdialog", { name: "Undo the AI change?" }));
  await userEvent.click(question.getByRole("button", { name: "Undo" }));

  expect(description).toHaveValue("The login fails since Monday");
  expect(screen.queryByText("Since when?")).not.toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Undo AI change" })).not.toBeInTheDocument();
  await waitFor(() => expect(screen.getByRole("textbox", { name: "Instruction" })).toHaveFocus());
});

it("undoes an AI change without a question if nothing was changed since", async () => {
  api.answer(`POST ${PATH}/suggestion`, {
    texts: { title: "Login fails", description: "From the AI", internalDescription: "" },
    feedback: "",
  });
  renderPage();
  await userEvent.type(await screen.findByRole("textbox", { name: "Instruction" }), "Shorter");
  await userEvent.click(screen.getByRole("button", { name: "Refine" }));
  await userEvent.click(await screen.findByRole("button", { name: "Undo AI change" }));

  expect(await findDescription()).toHaveValue("The login fails since Monday");
  // The button is gone, so the focus moves to its group.
  expect(screen.getByRole("group", { name: "AI" })).toHaveFocus();
});

it("keeps texts and instruction if the AI fails", async () => {
  api.fail(`POST ${PATH}/suggestion`, 502, "ai_unavailable");
  renderPage();
  await userEvent.type(await screen.findByRole("textbox", { name: "Instruction" }), "Shorter");
  await userEvent.click(screen.getByRole("button", { name: "Refine" }));

  expect(await screen.findByRole("alert")).toBeInTheDocument();
  expect(screen.getByRole("textbox", { name: "Instruction" })).toHaveValue("Shorter");
  expect(await findDescription()).toHaveValue("The login fails since Monday");
});

it("asks before unsaved changes are discarded", async () => {
  renderPage();
  await changeDescription("New");
  const leaving = new Event("beforeunload", { cancelable: true });
  window.dispatchEvent(leaving);
  expect(leaving.defaultPrevented).toBe(true);

  await userEvent.click(screen.getByRole("link", { name: "Cancel" }));
  const question = within(await screen.findByRole("alertdialog", { name: "Discard your changes?" }));
  await userEvent.click(question.getByRole("button", { name: "Discard" }));

  expect(await screen.findByRole("link", { name: "Edit" })).toBeInTheDocument();
  expect(changes()).toEqual([]);
});

it("edits a text that is too long only in Odoo", async () => {
  api.answer(`GET ${PATH}/texts`, { ...texts, description: { text: null, hash: "description-1", losses: [] } });
  renderPage();

  expect(await screen.findByText(/Too long to be edited here: Description\./)).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Edit in Odoo" })).toHaveAttribute("href", ticket.odooUrl);
  expect(screen.queryByRole("textbox", { name: "Description" })).not.toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Refine" })).not.toBeInTheDocument();
  expect(screen.getByRole("textbox", { name: "Title" })).toBeEnabled();
});

it.each([{ added: false }, { archived: true }])("offers no editing for a ticket with %o", async (state) => {
  api.answer(`GET ${PATH}`, { ...ticket, ...state });
  renderPage();

  expect(await screen.findByRole("heading", { level: 1, name: "Login fails" })).toBeInTheDocument();
  await waitFor(() => expect(screen.queryByRole("textbox", { name: "Title" })).not.toBeInTheDocument());
  expect(screen.queryByRole("link", { name: "Edit" })).not.toBeInTheDocument();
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
  renderPage(PATH);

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
