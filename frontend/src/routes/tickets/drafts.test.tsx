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
  target: { type: "helpdesk", id: 5, name: "Support Alpha", customer: "" },
  parent: null,
  archived: false,
  lastActivityAt: "2026-12-01T09:00:00+01:00",
  reopenableAt: null,
  ticket: null,
  files: [],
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
};

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /me", profile);
  api.answer("GET /tickets", { tickets: [listedTicket], drafts: [listedDraft], refreshError: null });
  api.answer("GET /ticket-drafts/3", draft);
  api.answer("GET /tickets/helpdesk/103", ticket);
  api.answer("GET /tickets/helpdesk/103/files", []);
  api.answer("GET /tickets/helpdesk/103/conversation", { messages: [], attachments: [] });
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
  await waitFor(() => expect(changes()).toEqual([{ name: "PATCH /ticket-drafts/3", body: { title: "Login broken" } }]));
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
    { name: "PATCH /ticket-drafts/3", body: { description: "Kim called. Twice." } },
    { name: "POST /ticket-drafts/3/ticket", body: undefined },
  ]);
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
  api.answer("GET /tickets/project/8797", { ...task, added: false });
  api.answer("GET /tickets/project/8797/files", []);
  api.answer("GET /tickets/project/8797/conversation", { messages: [], attachments: [] });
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
