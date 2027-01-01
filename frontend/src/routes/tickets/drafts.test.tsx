import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { TicketDraft } from "@/lib/ticket-drafts";
import type { TicketDetails } from "@/lib/tickets";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader as loadProtected, ErrorBoundary } from "../protected/protected";
import DraftPage, { clientLoader as loadDraftPage } from "./draft";
import TicketPage, { clientLoader as loadTicketPage } from "./ticket";
import Tickets, { clientLoader as loadTickets } from "./tickets";

const draft: TicketDraft = {
  id: 3,
  state: "open",
  title: "Login fails",
  rawText: "Kim called.",
  description: "Kim called.",
  internalDescription: "",
  includeRawText: false,
  releaseTicket: true,
  target: { type: "helpdesk", id: 5, name: "Support Alpha", customer: "" },
  parent: null,
  archived: false,
  lastActivityAt: "2026-12-01T09:00:00+01:00",
  reopenableAt: null,
  ticket: null,
  files: [],
  aiFeedback: "",
  undoable: null,
  byAssistant: false,
  version: 1,
};

const prepared: TicketDraft = {
  ...draft,
  description: "Prepared text",
  internalDescription: "Prepared internally",
  aiFeedback: "The deadline is missing.",
  undoable: "ai",
  version: 2,
};

const listedDraft = {
  id: 3,
  state: "open",
  title: "Login fails",
  type: "helpdesk",
  group: "Support Alpha",
  parent: null,
  lastActivityAt: "2026-12-02T09:00:00+01:00",
};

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
  rawText: "Kim called.",
};

const listedTicket = {
  type: "project",
  id: 8797,
  number: "8797",
  title: "Relaunch",
  stage: "Review",
  group: "Website",
  lastActivityAt: "2026-12-01T09:00:00+01:00",
  odooUrl: "https://odoo.example.com/odoo/project.task/8797",
  available: true,
  hasWaitingFiles: false,
  hasUnpostedNotes: false,
  customerMessage: null,
};

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /me", profile);
  api.answer("GET /tickets", { tickets: [listedTicket], drafts: [listedDraft], refreshError: null });
  api.answer("GET /ticket-drafts/3", draft);
  api.answer("GET /ticket-drafts/3/mcp-calls", []);
  api.answer("GET /tickets/helpdesk/103", ticket);
  api.answer("GET /tickets/helpdesk/103/files", []);
  api.answer("GET /tickets/helpdesk/103/mcp-calls", []);
  api.answer("GET /tickets/helpdesk/103/conversation", { messages: [], attachments: [], isTooLongForAi: false });
  api.answer("GET /tickets/helpdesk/103/notes", []);
  api.answer("GET /tickets/helpdesk/103/customer-message", { message: null });
  api.answer("GET /tickets/helpdesk/103/revisions", []);
});

afterEach(() => {
  vi.useRealTimers();
});

function renderPage(path: string) {
  const Stub = createRoutesStub([
    { path: "/login", Component: () => <h1>Sign in</h1> },
    {
      Component: Protected as never,
      loader: loadProtected,
      ErrorBoundary: ErrorBoundary as never,
      HydrateFallback: () => null,
      children: [
        { path: "/tickets", Component: Tickets as never, loader: loadTickets },
        { path: "/tickets/drafts/:id", Component: DraftPage as never, loader: loadDraftPage as never },
        { path: "/tickets/:type/:id", Component: TicketPage as never, loader: loadTicketPage as never },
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

it("sorts drafts into the list and asks before deleting one", async () => {
  api.answer("DELETE /ticket-drafts/3", undefined, 204);
  renderPage("/tickets");
  const [first, second] = await screen.findAllByRole("listitem");

  expect(within(first).getByRole("link", { name: "Login fails" })).toHaveAttribute("href", "/tickets/drafts/3");
  expect(within(first).getByText("Draft")).toBeInTheDocument();
  expect(within(second).getByRole("link", { name: "Relaunch" })).toBeInTheDocument();

  await userEvent.click(within(first).getByRole("button", { name: "Delete draft Login fails" }));
  const question = within(await screen.findByRole("alertdialog", { name: "Delete the draft?" }));
  expect(changes()).toEqual([]);

  api.answer("GET /tickets", { tickets: [listedTicket], drafts: [], refreshError: null });
  await userEvent.click(question.getByRole("button", { name: "Delete" }));
  await waitFor(() => expect(screen.queryByRole("link", { name: "Login fails" })).not.toBeInTheDocument());
  expect(changes()).toEqual([{ name: "DELETE /ticket-drafts/3", body: undefined }]);
});

it("creates a draft from a title or a raw text", async () => {
  api.answer("POST /ticket-drafts", draft, 201);
  renderPage("/tickets");
  await userEvent.click(await screen.findByRole("button", { name: "New ticket …" }));
  await userEvent.click(await screen.findByRole("button", { name: "Create draft" }));
  expect(await screen.findByRole("alert")).toHaveTextContent("Enter a title or a raw text.");
  expect(changes()).toEqual([]);

  await userEvent.type(screen.getByRole("textbox", { name: /Raw text/ }), "Kim called.");
  await userEvent.click(screen.getByRole("checkbox", { name: "Prepare the raw text with AI" }));
  await userEvent.click(screen.getByRole("button", { name: "Create draft" }));

  expect(await screen.findByRole("heading", { level: 1, name: "Login fails" })).toBeInTheDocument();
  expect(changes()).toEqual([{ name: "POST /ticket-drafts", body: { title: "", rawText: "Kim called." } }]);
});

it("saves a field when it is left, but only if it was changed", async () => {
  api.answer("PATCH /ticket-drafts/3", { ...draft, title: "Login broken" });
  renderPage("/tickets/drafts/3");
  const title = await screen.findByRole("textbox", { name: "Title" });

  await userEvent.click(title);
  await userEvent.tab();
  expect(changes()).toEqual([]);

  await userEvent.clear(title);
  await userEvent.type(title, "Login broken");
  await userEvent.tab();
  await waitFor(() => expect(changes()).toEqual([{ name: "PATCH /ticket-drafts/3", body: { title: "Login broken", version: 1 } }]));
});

it("keeps the page and the text once if saving fails", async () => {
  api.fail("PATCH /ticket-drafts/3", 409, "draft_locked");
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), " Twice.");
  await userEvent.click(screen.getByRole("link", { name: "Tickets", current: false }));

  expect(await screen.findByText(/^Not saved\./)).toBeInTheDocument();
  expect(await findDescription()).toHaveValue("Kim called. Twice.");
});

it("creates the ticket with the last text and opens it", async () => {
  api.answer("PATCH /ticket-drafts/3", { ...draft, description: "Kim called. Twice." });
  api.answer("POST /ticket-drafts/3/ticket", { type: "helpdesk", id: 103, warnings: ["sale_line_missing"] });
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), " Twice.");
  await userEvent.click(screen.getByRole("button", { name: "Create in Odoo" }));

  expect(await screen.findByText("Check the sale order line in Odoo.")).toBeInTheDocument();
  expect(await screen.findByRole("link", { name: /Open HD 9103 in Odoo/ })).toBeInTheDocument();
  expect(changes()).toEqual([
    { name: "PATCH /ticket-drafts/3", body: { description: "Kim called. Twice.", version: 1 } },
    { name: "POST /ticket-drafts/3/ticket", body: { version: 1 } },
  ]);
});

it("keeps typed text when the draft was changed elsewhere, in its own field", async () => {
  api.fail("PATCH /ticket-drafts/3", 409, "draft_outdated");
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), " Twice.");
  await userEvent.click(screen.getByRole("textbox", { name: "Title" }));
  expect(await screen.findByRole("alert")).toHaveTextContent("Not saved. The draft was changed elsewhere.");
  expect(await findDescription()).toHaveValue("Kim called. Twice.");

  // Nothing is sent before the user has decided.
  await userEvent.type(screen.getByRole("textbox", { name: "Title" }), "!");
  await userEvent.tab();
  expect(changes()).toHaveLength(1);
  await userEvent.type(screen.getByRole("textbox", { name: "Title" }), "{Backspace}");

  const other = { ...draft, title: "By Claude", description: "Text by Claude", version: 5 };
  api.answer("GET /ticket-drafts/3", other);
  api.answer("PATCH /ticket-drafts/3", { ...other, description: "Kim called. Twice.", version: 6 });
  await userEvent.click(screen.getByRole("button", { name: "Keep my text" }));

  await waitFor(() => expect(screen.queryByRole("alert")).not.toBeInTheDocument());
  expect(changes().at(-1)).toEqual({ name: "PATCH /ticket-drafts/3", body: { description: "Kim called. Twice.", version: 5 } });
  expect(await findDescription()).toHaveValue("Kim called. Twice.");
});

it("loads the version from elsewhere if the user wants it", async () => {
  api.fail("PATCH /ticket-drafts/3", 409, "draft_outdated");
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), " Twice.");
  await userEvent.click(screen.getByRole("button", { name: "Create in Odoo" }));
  expect(await screen.findByRole("group", { name: "Not saved" })).toHaveFocus();

  api.answer("GET /ticket-drafts/3", { ...draft, description: "Text by Claude", version: 5 });
  await userEvent.click(screen.getByRole("button", { name: "Load new version" }));

  await waitFor(async () => expect(await findDescription()).toHaveValue("Text by Claude"));
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  expect(changes()).toHaveLength(1);
});

it("creates no ticket from a version the user has not seen", async () => {
  api.fail("POST /ticket-drafts/3/ticket", 409, "draft_outdated");
  renderPage("/tickets/drafts/3");
  const create = await screen.findByRole("button", { name: "Create in Odoo" });
  api.answer("GET /ticket-drafts/3", { ...draft, description: "Text by Claude", version: 5 });
  await userEvent.click(create);

  expect(await screen.findByRole("alert")).toHaveTextContent("The draft was changed elsewhere. Check the current version.");
  expect(await findDescription()).toHaveValue("Text by Claude");
});

it("creates no ticket from an older text", async () => {
  api.fail("PATCH /ticket-drafts/3", 500, "unknown");
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), " Twice.");
  await userEvent.click(screen.getByRole("button", { name: "Create in Odoo" }));

  expect(await screen.findByText(/^Not saved\./)).toBeInTheDocument();
  expect(changes().map(({ name }) => name)).not.toContain("POST /ticket-drafts/3/ticket");
});

it("names what is missing", async () => {
  api.answer("GET /ticket-drafts/3", { ...draft, target: null });
  renderPage("/tickets/drafts/3");

  expect(await screen.findByText("Team or project missing")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Create in Odoo" })).toBeDisabled();
});

it("shows the reason of Odoo and keeps the draft", async () => {
  api.answer("POST /ticket-drafts/3/ticket", { code: "ticket_rejected", detail: "You may not create tickets." }, 422);
  renderPage("/tickets/drafts/3");
  await userEvent.click(await screen.findByRole("button", { name: "Create in Odoo" }));

  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo did not create the ticket: You may not create tickets.");
  expect(screen.getByRole("button", { name: "Create in Odoo" })).toBeEnabled();
  expect(screen.getByRole("group", { name: "Create in Odoo" })).toHaveFocus();
});

it("lets the user choose the ticket when the answer of Odoo got lost", async () => {
  api.fail("POST /ticket-drafts/3/ticket", 502, "creation_unclear");
  api.answer("GET /ticket-drafts/3/matches", [{ type: "helpdesk", id: 103, number: "9103", title: "Login fails", group: "Support Alpha" }]);
  api.answer("PUT /ticket-drafts/3/ticket", { type: "helpdesk", id: 103, warnings: [] });
  renderPage("/tickets/drafts/3");
  const create = await screen.findByRole("button", { name: "Create in Odoo" });
  api.answer("GET /ticket-drafts/3", { ...draft, state: "unclear", reopenableAt: new Date(Date.now() + 60_000).toISOString() });
  await userEvent.click(create);

  const use = await screen.findByRole("button", { name: "Use HD 9103" });
  expect(screen.queryByRole("button", { name: "Create in Odoo" })).not.toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Edit draft again" })).toBeDisabled();
  expect(await findDescription()).toHaveAttribute("readonly");

  await userEvent.click(use);
  expect(await screen.findByRole("link", { name: /Open HD 9103 in Odoo/ })).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "PUT /ticket-drafts/3/ticket", body: { id: 103 } });
});

it("marks a subtask of Claude", async () => {
  api.answer("GET /ticket-drafts/3", { ...draft, byAssistant: true });
  renderPage("/tickets/drafts/3");

  expect(await screen.findByText("Claude")).toBeInTheDocument();
});

it("opens an unclear draft again as soon as Odoo is done", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true, now: new Date("2026-12-29T12:00:00Z") });
  const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
  api.answer("GET /ticket-drafts/3", { ...draft, state: "unclear", reopenableAt: "2026-12-29T12:01:00Z" });
  api.answer("GET /ticket-drafts/3/matches", []);
  api.answer("DELETE /ticket-drafts/3/lock", undefined, 204);
  renderPage("/tickets/drafts/3");
  const reopen = await screen.findByRole("button", { name: "Edit draft again" });
  expect(await screen.findByText("No matching ticket in Odoo.")).toBeInTheDocument();
  expect(reopen).toBeDisabled();

  act(() => vi.advanceTimersByTime(60_000));
  expect(reopen).toBeEnabled();

  api.answer("GET /ticket-drafts/3", draft);
  await user.click(reopen);
  expect(await screen.findByRole("button", { name: "Create in Odoo" })).toBeInTheDocument();
});

it("shows the preview the API creates", async () => {
  api.answer("POST /ticket-drafts/preview", { html: "<p>Kim <strong>called</strong></p>" });
  renderPage("/tickets/drafts/3");
  const views = within(await screen.findByRole("radiogroup", { name: "View of Description" }));
  await userEvent.click(views.getByRole("radio", { name: "Preview" }));

  expect(await screen.findByText("called")).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "POST /ticket-drafts/preview", body: { markdown: "Kim called." } });
});

it("starts a subtask only below an own main task", async () => {
  const task = { ...ticket, type: "project", id: 8797, number: "8797", title: "Relaunch", rawText: null };
  const parent = { type: "project", id: 8797, number: "8797", title: "Relaunch", group: "Website" };
  api.answer("GET /tickets/project/8797/revisions", []);
  api.answer("GET /tickets/project/8797", { ...task, added: false });
  api.answer("GET /tickets/project/8797/files", []);
  api.answer("GET /tickets/project/8797/mcp-calls", []);
  api.answer("GET /tickets/project/8797/conversation", { messages: [], attachments: [], isTooLongForAi: false });
  api.answer("GET /tickets/project/8797/notes", []);
  api.answer("GET /tickets/project/8797/customer-message", { message: null });
  api.answer("PUT /tickets/project/8797/entry", undefined, 204);
  api.answer("POST /ticket-drafts", { ...draft, title: "", target: null, parent }, 201);
  api.answer("GET /ticket-drafts/3", { ...draft, title: "", rawText: "", target: null, parent });
  renderPage("/tickets/project/8797");
  const add = await screen.findByRole("button", { name: "Add" });
  expect(screen.queryByRole("button", { name: "New subtask" })).not.toBeInTheDocument();

  api.answer("GET /tickets/project/8797", task);
  await userEvent.click(add);
  await userEvent.click(await screen.findByRole("button", { name: "New subtask" }));

  expect(await screen.findByRole("heading", { level: 1, name: "Untitled draft" })).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "8797 Relaunch" })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Choose …" })).not.toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "POST /ticket-drafts", body: { parentId: 8797 } });
});

it("leads a created draft to its ticket", async () => {
  api.answer("GET /ticket-drafts/3", {
    ...draft,
    state: "created",
    ticket: { type: "helpdesk", id: 103, number: "9103", title: "Login fails", group: "Support Alpha" },
  });
  renderPage("/tickets/drafts/3");

  expect(await screen.findByRole("link", { name: /Open HD 9103 in Odoo/ })).toBeInTheDocument();
  expect(screen.getByText("Raw text")).toBeInTheDocument();
});

it("prepares a new draft right away, but only once", async () => {
  api.answer("POST /ticket-drafts", draft, 201);
  api.answer("POST /ticket-drafts/3/preparation", prepared);
  renderPage("/tickets");
  await userEvent.click(await screen.findByRole("button", { name: "New ticket …" }));
  await userEvent.type(await screen.findByRole("textbox", { name: /Raw text/ }), "Kim called.");
  await userEvent.click(screen.getByRole("button", { name: "Create draft" }));

  expect(await screen.findByText("The deadline is missing.")).toBeInTheDocument();
  expect(await findDescription()).toHaveValue("Prepared text");
  expect(changes()).toEqual([
    { name: "POST /ticket-drafts", body: { title: "", rawText: "Kim called." } },
    { name: "POST /ticket-drafts/3/preparation", body: { version: 1, instruction: "" } },
  ]);
});

it("does not prepare a new draft without a raw text", async () => {
  api.answer("POST /ticket-drafts", draft, 201);
  renderPage("/tickets");
  await userEvent.click(await screen.findByRole("button", { name: "New ticket …" }));
  await userEvent.type(await screen.findByRole("textbox", { name: "Title" }), "Login fails");
  await userEvent.click(screen.getByRole("button", { name: "Create draft" }));

  expect(await screen.findByRole("button", { name: "Prepare with AI" })).toBeEnabled();
  expect(changes().map(({ name }) => name)).toEqual(["POST /ticket-drafts"]);
});

it("saves open changes before the AI works and locks the draft meanwhile", async () => {
  let finish = () => {};
  api.answer("PATCH /ticket-drafts/3", { ...draft, description: "Kim called. Twice." });
  api.answer("POST /ticket-drafts/3/preparation", prepared);
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), " Twice.");
  const fetchFake = fetch;
  vi.stubGlobal("fetch", async (url: string, init: RequestInit) => {
    if (url.endsWith("/preparation")) {
      await new Promise<void>((resolve) => {
        finish = resolve;
      });
    }

    return fetchFake(url, init);
  });
  await userEvent.click(screen.getByRole("button", { name: "Prepare with AI" }));

  expect(await screen.findByText("Preparing the draft …")).toBeInTheDocument();
  expect(await findDescription()).toHaveAttribute("readonly");
  expect(screen.getByRole("button", { name: "Create in Odoo" })).toBeDisabled();
  expect(screen.getByRole("button", { name: "Archive" })).toBeDisabled();
  expect(changes()).toEqual([{ name: "PATCH /ticket-drafts/3", body: { description: "Kim called. Twice.", version: 1 } }]);

  act(() => finish());
  await waitFor(async () => expect(await findDescription()).toHaveValue("Prepared text"));
  expect(await findDescription()).not.toHaveAttribute("readonly");
  expect(screen.getByRole("button", { name: "Create in Odoo" })).toBeEnabled();
});

it("shows the answer of the AI over a text that was typed back", async () => {
  api.answer("POST /ticket-drafts/3/preparation", prepared);
  renderPage("/tickets/drafts/3");
  await userEvent.type(await findDescription(), "x{Backspace}");
  await userEvent.click(screen.getByRole("button", { name: "Prepare with AI" }));

  await waitFor(async () => expect(await findDescription()).toHaveValue("Prepared text"));
  expect(changes().map(({ name }) => name)).toEqual(["POST /ticket-drafts/3/preparation"]);
});

it("refines with an instruction, which stays after an error", async () => {
  api.fail("POST /ticket-drafts/3/preparation", 503, "ai_unavailable");
  renderPage("/tickets/drafts/3");
  const instruction = await screen.findByRole("textbox", { name: "Instruction" });
  const refine = screen.getByRole("button", { name: "Refine" });
  expect(refine).toBeDisabled();

  await userEvent.type(instruction, "Shorter");
  await userEvent.click(refine);
  expect(await screen.findByRole("alert")).toHaveTextContent("The AI does not respond. Try again in a moment.");
  expect(screen.getByRole("group", { name: "AI preparation" })).toHaveFocus();
  expect(instruction).toHaveValue("Shorter");
  expect(await findDescription()).toHaveValue("Kim called.");

  api.answer("POST /ticket-drafts/3/preparation", { ...prepared, aiFeedback: "" });
  await userEvent.click(refine);
  expect(await screen.findByText("No open points.")).toBeInTheDocument();
  expect(instruction).toHaveValue("");
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  expect(changes().at(-1)).toEqual({ name: "POST /ticket-drafts/3/preparation", body: { version: 1, instruction: "Shorter" } });
});

it("shows the newer texts if the answer of the AI was discarded", async () => {
  api.fail("POST /ticket-drafts/3/preparation", 409, "draft_changed");
  renderPage("/tickets/drafts/3");
  const prepare = await screen.findByRole("button", { name: "Prepare with AI" });
  api.answer("GET /ticket-drafts/3", { ...draft, description: "From the second tab" });
  await userEvent.click(prepare);

  expect(await screen.findByRole("alert")).toHaveTextContent("The draft was changed meanwhile");
  expect(await findDescription()).toHaveValue("From the second tab");
});

it("needs a text or an instruction", async () => {
  api.answer("GET /ticket-drafts/3", { ...draft, rawText: "", description: "" });
  renderPage("/tickets/drafts/3");

  expect(await screen.findByRole("button", { name: "Prepare with AI" })).toBeDisabled();
  expect(screen.getByText("Raw text or description missing")).toBeInTheDocument();
  await userEvent.type(screen.getByRole("textbox", { name: "Instruction" }), "Describe a login page");
  expect(screen.getByRole("button", { name: "Refine" })).toBeEnabled();
});

it("undoes the AI change and asks if that would lose changes", async () => {
  api.answer("GET /ticket-drafts/3", prepared);
  api.fail("DELETE /ticket-drafts/3/preparation?version=2", 409, "changed_since_ai");
  api.answer("DELETE /ticket-drafts/3/preparation?version=2&discardChanges=1", draft);
  renderPage("/tickets/drafts/3");
  await userEvent.click(await screen.findByRole("button", { name: "Undo AI change" }));

  const question = within(await screen.findByRole("alertdialog", { name: "Undo the AI change?" }));
  await userEvent.click(question.getByRole("button", { name: "Undo" }));

  await waitFor(async () => expect(await findDescription()).toHaveValue("Kim called."));
  expect(screen.queryByRole("button", { name: "Undo AI change" })).not.toBeInTheDocument();
  expect(screen.queryByText("The deadline is missing.")).not.toBeInTheDocument();
});

it("undoes a change by Claude and shows what it did", async () => {
  api.answer("GET /ticket-drafts/3", { ...draft, description: "By Claude", undoable: "assistant", version: 2 });
  api.answer("GET /ticket-drafts/3/mcp-calls", [
    { id: 1, tool: "change_draft", result: "ok", details: ["description", "target"], createdAt: "2026-12-02T09:00:00+01:00" },
  ]);
  api.fail("DELETE /ticket-drafts/3/preparation?version=2", 409, "changed_since_ai");
  api.answer("DELETE /ticket-drafts/3/preparation?version=2&discardChanges=1", { ...draft, version: 3 });
  renderPage("/tickets/drafts/3");
  await userEvent.click(await screen.findByText("Claude activity"));
  expect(screen.getByText("Change the draft: description, team or project")).toBeInTheDocument();
  expect(screen.queryByText("No open points.")).not.toBeInTheDocument();

  await userEvent.click(screen.getByRole("button", { name: "Undo change by Claude" }));
  const question = within(await screen.findByRole("alertdialog", { name: "Undo the change by Claude?" }));
  await userEvent.click(question.getByRole("button", { name: "Undo" }));

  await waitFor(async () => expect(await findDescription()).toHaveValue("Kim called."));
  expect(screen.queryByRole("button", { name: "Undo change by Claude" })).not.toBeInTheDocument();
});
