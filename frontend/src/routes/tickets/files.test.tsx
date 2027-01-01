import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { TicketDraft } from "@/lib/ticket-drafts";
import type { WaitingFile } from "@/lib/ticket-files";
import type { TicketDetails } from "@/lib/tickets";
import { createFakeApi } from "@/test/fake-api";
import DraftPage, { clientLoader as loadDraftPage } from "./draft";
import TicketPage, { clientLoader as loadTicketPage } from "./ticket";

const waiting: WaitingFile = { id: 7, name: "notes.txt", mimeType: "text/plain", size: 2048, state: "waiting" };

const draft: TicketDraft = {
  id: 3,
  state: "open",
  title: "Login fails",
  rawText: "",
  description: "",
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

const TRANSFER = "POST /tickets/helpdesk/103/files/transfer";

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /ticket-drafts/3", draft);
  api.answer("GET /ticket-drafts/3/mcp-calls", []);
  api.answer("POST /ticket-drafts/3/files", waiting, 201);
  api.answer("POST /ticket-drafts/3/ticket", { type: "helpdesk", id: 103, warnings: [] });
  api.answer("DELETE /ticket-files/7", undefined, 204);
  api.answer("GET /tickets/helpdesk/103", ticket);
  api.answer("GET /tickets/helpdesk/103/files", []);
  api.answer("POST /tickets/helpdesk/103/files", waiting, 201);
  api.answer(TRANSFER, { files: [], refusal: null });
  api.answer("GET /tickets/helpdesk/103/mcp-calls", []);
  api.answer("GET /tickets/helpdesk/103/conversation", { messages: [], attachments: [], isTooLongForAi: false });
  api.answer("GET /tickets/helpdesk/103/notes", []);
  api.answer("GET /tickets/helpdesk/103/customer-message", { message: null });
  api.answer("GET /tickets/helpdesk/103/revisions", []);
});

function renderPage(path: string) {
  const Stub = createRoutesStub([
    { path: "/tickets/drafts/:id", Component: DraftPage as never, loader: loadDraftPage as never, HydrateFallback: () => null },
    { path: "/tickets/:type/:id", Component: TicketPage as never, loader: loadTicketPage as never, HydrateFallback: () => null },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[path]} />
    </ToastProvider>,
  );
}

const createFile = (name: string) => new File(["Some notes"], name);
const requestNames = () => api.requests.map(({ name }) => name);
const countRequests = (name: string) => requestNames().filter((other) => other === name).length;
const findFileList = () => screen.findByRole("list", { name: "Files that are not in Odoo yet" });

it("adds files to a draft and removes them", async () => {
  renderPage("/tickets/drafts/3");

  await userEvent.upload(await screen.findByLabelText("Files", { selector: "input" }), createFile("notes.txt"));

  expect(within(await findFileList()).getByText("notes.txt")).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "POST /ticket-drafts/3/files", body: "notes.txt" });

  await userEvent.click(screen.getByRole("button", { name: "Remove notes.txt" }));

  await waitFor(() => expect(screen.queryByText("notes.txt")).not.toBeInTheDocument());
  expect(screen.getByRole("group", { name: "Files" })).toHaveFocus();
});

it("names a refused file and does not send one that is too large", async () => {
  api.fail("POST /ticket-drafts/3/files", 422, "file_content_mismatch");
  const large = createFile("video.zip");
  Object.defineProperty(large, "size", { value: 10 * 1024 * 1024 + 1 });
  renderPage("/tickets/drafts/3");

  await userEvent.upload(await screen.findByLabelText("Files", { selector: "input" }), [large, createFile("image.png")]);

  const alerts = await screen.findAllByRole("alert");
  expect(alerts.map(({ textContent }) => textContent)).toEqual([
    "video.zip: The file is larger than 10 MB.",
    "image.png: The content does not match the file extension.",
  ]);
  expect(countRequests("POST /ticket-drafts/3/files")).toBe(1);
});

it("transfers the files of a draft after creating the ticket", async () => {
  api.answer("GET /ticket-drafts/3", { ...draft, files: [waiting] });
  renderPage("/tickets/drafts/3");

  await userEvent.click(await screen.findByRole("button", { name: "Create in Odoo" }));

  expect(await screen.findByText("Ticket created in Odoo")).toBeInTheDocument();
  expect(requestNames().indexOf(TRANSFER)).toBeGreaterThan(requestNames().indexOf("POST /ticket-drafts/3/ticket"));
  expect(screen.queryByText("Not all files were transferred.")).not.toBeInTheDocument();
});

it("opens the ticket when its files did not arrive and transfers them again", async () => {
  api.answer("GET /ticket-drafts/3", { ...draft, files: [waiting] });
  api.answer("GET /tickets/helpdesk/103/files", [waiting]);
  api.fail(TRANSFER, 503, "odoo_unreachable");
  renderPage("/tickets/drafts/3");

  await userEvent.click(await screen.findByRole("button", { name: "Create in Odoo" }));

  expect(await screen.findByText("Not all files were transferred.")).toBeInTheDocument();
  // The draft has a list with the same name, and it stays until the ticket is loaded.
  expect(await screen.findByText("Not transferred")).toBeInTheDocument();
  await userEvent.click(screen.getByRole("button", { name: "Retry" }));
  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo does not respond.");

  api.answer(TRANSFER, { files: [], refusal: null });
  api.answer("GET /tickets/helpdesk/103/files", []);
  await userEvent.click(screen.getByRole("button", { name: "Retry" }));

  await waitFor(() => expect(screen.queryByText("Not transferred")).not.toBeInTheDocument());
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  expect(screen.getByRole("group", { name: "Attachments" })).toHaveFocus();
});

it("transfers a file of a ticket right away and shows it", async () => {
  renderPage("/tickets/helpdesk/103");
  const input = await screen.findByLabelText("Files");
  api.answer("GET /tickets/helpdesk/103/mcp-calls", []);
  api.answer("GET /tickets/helpdesk/103/conversation", {
    messages: [],
    attachments: [{ id: 9, name: "notes.txt", mimeType: "text/plain", size: 10, url: "https://odoo.example.com/web/content/9" }],
  });

  await userEvent.upload(input, createFile("notes.txt"));

  expect(await screen.findByRole("link", { name: "Download notes.txt from Odoo (new tab)" })).toBeInTheDocument();
  expect(countRequests(TRANSFER)).toBe(1);
});

it("does not transfer when the API took no file", async () => {
  api.fail("POST /tickets/helpdesk/103/files", 422, "file_type_not_allowed");
  renderPage("/tickets/helpdesk/103");

  await userEvent.upload(await screen.findByLabelText("Files"), createFile("setup.exe"), { applyAccept: false });

  expect(await screen.findByRole("alert")).toHaveTextContent("setup.exe: This file type is not allowed.");
  expect(countRequests(TRANSFER)).toBe(0);
});

it("names the file Odoo refused", async () => {
  api.answer("GET /tickets/helpdesk/103/files", [waiting]);
  api.answer(TRANSFER, { files: [waiting], refusal: "notes.txt: Not this one." });
  renderPage("/tickets/helpdesk/103");

  await userEvent.click(await screen.findByRole("button", { name: "Retry" }));

  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo did not accept a file. notes.txt: Not this one.");
});

it("does not remove a file that may be in Odoo", async () => {
  api.answer("GET /tickets/helpdesk/103/files", [{ ...waiting, state: "unclear" }]);
  renderPage("/tickets/helpdesk/103");

  expect(within(await findFileList()).getByText("Not confirmed")).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Remove notes.txt" })).not.toBeInTheDocument();
});

it("offers no upload for a ticket outside of the own list", async () => {
  api.answer("GET /tickets/helpdesk/103", { ...ticket, added: false });
  renderPage("/tickets/helpdesk/103");

  expect(await screen.findByText("No messages.")).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Add files" })).not.toBeInTheDocument();
  expect(screen.queryByRole("heading", { name: "Attachments" })).not.toBeInTheDocument();
});
