import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { ListedTicket, TicketDetails } from "@/lib/tickets";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader as loadProtected, ErrorBoundary } from "../protected/protected";
import TicketArchive, { clientLoader as loadArchive } from "./archive";
import TicketPage, { clientLoader as loadTicketPage } from "./ticket";
import Tickets, { clientLoader as loadTickets } from "./tickets";

const listed: ListedTicket = {
  type: "helpdesk",
  id: 7001,
  number: "5218",
  title: "Excel export fails",
  stage: "In progress",
  group: "Support",
  lastActivityAt: "2026-12-01T09:00:00+01:00",
  odooUrl: "https://odoo.example.com/odoo/helpdesk.ticket/7001",
  available: true,
  hasWaitingFiles: false,
  hasUnpostedNotes: false,
  customerMessage: null,
  released: false,
};

const task: TicketDetails = {
  type: "project",
  id: 8797,
  number: "8797",
  title: "Relaunch",
  stage: "Review",
  group: "Website",
  odooUrl: "https://odoo.example.com/odoo/project.task/8797",
  parent: null,
  subtasks: [{ id: 8801, number: "8801", title: "Build the header", stage: "Open" }],
  added: true,
  archived: false,
  released: false,
  favorite: false,
  rawText: null,
};

const subtask: TicketDetails = {
  ...task,
  id: 8801,
  number: "8801",
  title: "Build the header",
  parent: { id: 8797, number: "8797", title: "Relaunch", stage: null },
  subtasks: [],
  added: false,
};

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  window.localStorage.clear();
  api = createFakeApi();
  api.answer("GET /me", profile);
  api.answer("GET /tickets", { tickets: [listed], drafts: [], refreshError: null });
  api.answer("GET /tickets?archived=1", { tickets: [], drafts: [], refreshError: null });
  api.answer("GET /tickets/project/8797", task);
  api.answer("GET /tickets/project/8797/conversation", { messages: [], attachments: [], isTooLongForAi: false });
  api.answer("GET /tickets/project/8797/notes", []);
  api.answer("GET /tickets/project/8797/customer-message", { message: null });
  api.answer("GET /tickets/project/8797/revisions", []);
  api.answer("GET /tickets/project/8797/files", []);
  api.answer("GET /tickets/project/8797/mcp-calls", []);
  api.answer("GET /tickets/project/8801/mcp-calls", []);
  api.answer("GET /tickets/project/8801/files", []);
  api.answer("GET /tickets/project/8801", subtask);
  api.answer("GET /tickets/project/8801/conversation", { messages: [], attachments: [], isTooLongForAi: false });
  api.answer("GET /tickets/project/8801/notes", []);
  api.answer("GET /tickets/project/8801/customer-message", { message: null });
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
        { path: "/tickets/archive", Component: TicketArchive as never, loader: loadArchive },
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

const requestNames = () => api.requests.map(({ name }) => name);

it("lists the own tickets", async () => {
  renderPage("/tickets");
  const item = within(await screen.findByRole("listitem"));

  expect(item.getByRole("link", { name: "Excel export fails" })).toHaveAttribute("href", "/tickets/helpdesk/7001");
  expect(item.getByRole("link", { name: "Open HD 5218 in Odoo (new tab)" })).toHaveAttribute("href", listed.odooUrl);
  expect(item.getByText("In progress")).toBeInTheDocument();
  expect(item.queryByText("Not available in Odoo")).not.toBeInTheDocument();
});

it("shows the last known values when Odoo does not respond", async () => {
  api.answer("GET /tickets", { tickets: [{ ...listed, available: false }], drafts: [], refreshError: "odoo_unreachable" });
  renderPage("/tickets");

  expect(await screen.findByText(/Odoo does not respond.*last known values/)).toBeInTheDocument();
  expect(screen.getByText("Not available in Odoo")).toBeInTheDocument();
  expect(screen.queryByRole("link", { name: /in Odoo/ })).not.toBeInTheDocument();
});

it("marks tickets with something that is not in Odoo", async () => {
  api.answer("GET /tickets", {
    tickets: [
      { ...listed, hasUnpostedNotes: true, hasWaitingFiles: true, customerMessage: "waiting" },
      { ...listed, id: 7002, number: "5219" },
    ],
    drafts: [],
    refreshError: null,
  });
  renderPage("/tickets");
  const [marked, other] = await screen.findAllByRole("listitem");

  expect(within(marked).getByText("Note not posted")).toBeInTheDocument();
  expect(within(marked).getByText("Files not transferred")).toBeInTheDocument();
  expect(within(other).queryByText(/not (posted|transferred)/)).not.toBeInTheDocument();
});

it("shows empty lists", async () => {
  api.answer("GET /tickets", { tickets: [], drafts: [], refreshError: null });
  renderPage("/tickets");
  expect(await screen.findByText("No tickets in your list.")).toBeInTheDocument();

  await userEvent.click(screen.getByRole("link", { name: "Archive" }));
  expect(await screen.findByText("No archived tickets.")).toBeInTheDocument();
});

it("archives a ticket and takes it back", async () => {
  api.answer("PATCH /tickets/helpdesk/7001/entry", undefined, 204);
  renderPage("/tickets");
  const archive = await screen.findByRole("button", { name: "Archive HD 5218" });

  api.answer("GET /tickets", { tickets: [], drafts: [], refreshError: null });
  await userEvent.click(archive);
  expect(await screen.findByText("No tickets in your list.")).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "PATCH /tickets/helpdesk/7001/entry", body: { archived: true } });

  api.answer("GET /tickets", { tickets: [listed], drafts: [], refreshError: null });
  await userEvent.click(await screen.findByText("Undo"));
  expect(await screen.findByRole("link", { name: "Excel export fails" })).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "PATCH /tickets/helpdesk/7001/entry", body: { archived: false } });
});

it("takes the removal of an archived ticket back into the archive", async () => {
  api.answer("GET /tickets?archived=1", { tickets: [listed], drafts: [], refreshError: null });
  api.answer("DELETE /tickets/helpdesk/7001/entry", undefined, 204);
  api.answer("PUT /tickets/helpdesk/7001/entry", undefined, 204);
  api.answer("PATCH /tickets/helpdesk/7001/entry", undefined, 204);
  renderPage("/tickets/archive");
  await userEvent.click(await screen.findByRole("button", { name: "Remove HD 5218 from the list" }));
  await userEvent.click(await screen.findByText("Undo"));

  await waitFor(() =>
    expect(requestNames().filter((name) => name.endsWith("/entry"))).toEqual([
      "DELETE /tickets/helpdesk/7001/entry",
      "PUT /tickets/helpdesk/7001/entry",
      "PATCH /tickets/helpdesk/7001/entry",
    ]),
  );
});

it("tells when a change fails", async () => {
  api.fail("PATCH /tickets/helpdesk/7001/entry", 404, "ticket_not_in_list");
  renderPage("/tickets");
  await userEvent.click(await screen.findByRole("button", { name: "Archive HD 5218" }));

  expect(await screen.findByText("The ticket is not in your list anymore.")).toBeInTheDocument();
  expect(screen.queryByText("Undo")).not.toBeInTheDocument();
});

it("adds a ticket with the finder", async () => {
  api.answer("GET /tickets", { tickets: [], drafts: [], refreshError: null });
  api.answer("GET /ticket-finder/favorites", [{ ...listed, favorite: true, added: false }]);
  api.answer("PUT /tickets/helpdesk/7001/entry", undefined, 204);
  renderPage("/tickets");
  await userEvent.click(await screen.findByRole("button", { name: "Add ticket …" }));

  api.answer("GET /tickets", { tickets: [listed], drafts: [], refreshError: null });
  await userEvent.click(await screen.findByRole("button", { name: "Add HD 5218" }));
  await userEvent.click(screen.getByRole("button", { name: "Close" }));

  expect(await screen.findByRole("link", { name: "Excel export fails" })).toBeInTheDocument();
});

it("only views a subtask until it is added", async () => {
  api.answer("PUT /tickets/project/8801/entry", undefined, 204);
  renderPage("/tickets/project/8797");
  await userEvent.click(await screen.findByRole("link", { name: "Build the header" }));

  expect(await screen.findByRole("heading", { level: 1, name: "Build the header" })).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "8797 Relaunch" })).toHaveAttribute("href", "/tickets/project/8797");
  expect(screen.queryByRole("button", { name: "Remove" })).not.toBeInTheDocument();
  expect(requestNames()).not.toContain("PUT /tickets/project/8801/entry");

  api.answer("GET /tickets/project/8801", { ...subtask, added: true });
  await userEvent.click(screen.getByRole("button", { name: "Add" }));

  expect(await screen.findByRole("button", { name: "Remove" })).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "PUT /tickets/project/8801/entry", body: { released: true } });
});

it("releases a ticket for Claude and ends the release", async () => {
  api.answer("PATCH /tickets/project/8797/entry", undefined, 204);
  renderPage("/tickets/project/8797");
  const release = await screen.findByRole("checkbox", { name: "Release for Claude" });
  expect(release).not.toBeChecked();

  api.answer("GET /tickets/project/8797", { ...task, released: true });
  await userEvent.click(release);
  await waitFor(() => expect(release).toBeChecked());
  expect(api.requests).toContainEqual({ name: "PATCH /tickets/project/8797/entry", body: { released: true } });

  api.answer("GET /tickets/project/8797", task);
  await userEvent.click(release);
  await waitFor(() => expect(release).not.toBeChecked());
  expect(api.requests).toContainEqual({ name: "PATCH /tickets/project/8797/entry", body: { released: false } });
});

it("shows what Claude did with the ticket", async () => {
  api.answer("GET /tickets/project/8797/mcp-calls", [
    { id: 3, tool: "read_ticket", result: "ok", details: [], createdAt: "2026-12-02T09:00:00+01:00" },
    { id: 2, tool: "read_ticket", result: "odoo_unreachable", details: [], createdAt: "2026-12-01T10:00:00+01:00" },
    { id: 1, tool: "request_ticket_release", result: "pending", details: [], createdAt: "2026-12-01T09:00:00+01:00" },
  ]);
  renderPage("/tickets/project/8797");
  await userEvent.click(await screen.findByText("Claude activity"));

  const [, read, failed, request] = screen.getAllByRole("row");
  expect(within(read).getByText("Read the ticket")).toBeInTheDocument();
  expect(within(read).getByText("Done")).toBeInTheDocument();
  expect(within(failed).getByText("Odoo does not respond. Try again in a moment.")).toBeInTheDocument();
  expect(within(request).getByText("Request sent")).toBeInTheDocument();
});

it("names what Claude changed", async () => {
  api.answer("GET /tickets/project/8797/mcp-calls", [
    { id: 3, tool: "create_subtask", result: "ok", details: ["8801"], createdAt: "2026-12-02T09:00:00+01:00" },
    { id: 2, tool: "change_ticket", result: "started", details: ["internalDescription"], createdAt: "2026-12-01T10:00:00+01:00" },
    { id: 1, tool: "post_note", result: "note_unclear", details: [], createdAt: "2026-12-01T09:00:00+01:00" },
  ]);
  renderPage("/tickets/project/8797");
  await userEvent.click(await screen.findByText("Claude activity"));

  const [, subtaskRow, change, note] = screen.getAllByRole("row");
  expect(within(subtaskRow).getByText("Create a subtask: 8801")).toBeInTheDocument();
  expect(within(change).getByText("Change the ticket: internal description")).toBeInTheDocument();
  expect(within(change).getByText("Not finished")).toBeInTheDocument();
  expect(within(note).getByText("Post a note")).toBeInTheDocument();
  expect(within(note).getByText("Not confirmed by Odoo")).toBeInTheDocument();
});

it("marks subtasks of Claude that are not confirmed", async () => {
  const draft = { id: 3, state: "unclear", title: "Part", type: "project", group: "Shop", parent: null, lastActivityAt: "2026-12-01T09:00:00+01:00" };
  api.answer("GET /tickets", { tickets: [], drafts: [{ ...draft, byAssistant: true }, { ...draft, id: 4, byAssistant: false }], refreshError: null });
  renderPage("/tickets");
  const [marked, other] = await screen.findAllByRole("listitem");

  expect(within(marked).getByText("Claude")).toBeInTheDocument();
  expect(within(other).queryByText("Claude")).not.toBeInTheDocument();
});

it("marks released tickets in the list", async () => {
  api.answer("GET /tickets", { tickets: [{ ...listed, released: true }], drafts: [], refreshError: null });
  renderPage("/tickets");

  expect(await screen.findByText("Released for Claude")).toBeInTheDocument();
});

it("reads a description only when it is opened", async () => {
  api.answer("GET /tickets/project/8797/descriptions/internal", { html: "<p>Only for <strong>us</strong></p>" });
  api.answer("GET /tickets/project/8797/descriptions/public", { html: "" });
  renderPage("/tickets/project/8797");
  const internal = await screen.findByText("Internal description");
  expect(requestNames().some((name) => name.includes("/descriptions/"))).toBe(false);

  await userEvent.click(internal);
  expect(await screen.findByText("us")).toBeInTheDocument();
  expect(requestNames()).not.toContain("GET /tickets/project/8797/descriptions/public");

  await userEvent.click(screen.getByText("Description"));
  expect(await screen.findByText("No text.")).toBeInTheDocument();
});

it("shows the conversation and the attachments", async () => {
  api.answer("GET /tickets/project/8797/conversation", {
    messages: [
      { id: 2, date: "2026-12-02T09:00:00+01:00", author: "Anna", internal: true, html: "<p>Checked</p>", attachments: ["log.txt"] },
      { id: 1, date: "2026-12-01T09:00:00+01:00", author: "Ben", internal: false, html: "<p>Hello</p>", attachments: [] },
    ],
    attachments: [{ id: 5, name: "log.txt", mimeType: "text/plain", size: 2048, url: "https://odoo.example.com/web/content/5?download=true" }],
  });
  renderPage("/tickets/project/8797");

  const note = within(await screen.findByRole("article", { name: "Internal note from Anna" }));
  expect(note.getByText("Checked")).toBeInTheDocument();
  expect(note.getByText("log.txt")).toBeInTheDocument();
  expect(screen.getByRole("article", { name: "Message from Ben" })).toBeInTheDocument();
  expect(screen.getByRole("cell", { name: "2 KB" })).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Download log.txt from Odoo (new tab)" })).toHaveAttribute(
    "href",
    "https://odoo.example.com/web/content/5?download=true",
  );
});

it("keeps the ticket visible when the conversation fails", async () => {
  api.fail("GET /tickets/project/8797/conversation", 502, "odoo_error");
  renderPage("/tickets/project/8797");

  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo answered with an error.");
  expect(screen.getByRole("heading", { level: 1, name: "Relaunch" })).toBeInTheDocument();
});

it("explains why a ticket cannot be shown and loads it again", async () => {
  api.fail("GET /tickets/project/8797", 503, "odoo_unreachable");
  renderPage("/tickets/project/8797");
  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo does not respond.");

  api.answer("GET /tickets/project/8797", task);
  await userEvent.click(screen.getByRole("button", { name: "Reload" }));
  expect(await screen.findByRole("heading", { level: 1, name: "Relaunch" })).toBeInTheDocument();
});

it.each(["/tickets/lead/1", "/tickets/project/0", "/tickets/project/abc"])("does not know the page %s", async (path) => {
  renderPage(path);

  expect(await screen.findByRole("heading", { name: "Page not found" })).toBeInTheDocument();
});

it.each([
  ["the list", "/tickets", "GET /tickets"],
  ["a ticket", "/tickets/project/8797", "GET /tickets/project/8797"],
  ["the conversation", "/tickets/project/8797", "GET /tickets/project/8797/conversation"],
])("leads to the login when the session ends while loading %s", async (_, path, request) => {
  api.fail(request, 401, "not_authenticated");
  renderPage(path);

  expect(await screen.findByRole("heading", { name: "Sign in" })).toBeInTheDocument();
});
