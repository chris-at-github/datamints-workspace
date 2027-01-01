import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { CustomerMessage, MessageSending } from "@/lib/customer-messages";
import type { WaitingFile } from "@/lib/ticket-files";
import type { TicketAttachment, TicketDetails } from "@/lib/tickets";
import type { NewMessage } from "@/lib/notifications";
import { NotificationsContext } from "@/lib/use-notifications";
import { createFakeApi } from "@/test/fake-api";
import TicketPage, { clientLoader as loadTicketPage } from "./ticket";

const PATH = "/tickets/helpdesk/103";
const DRAFT = `${PATH}/customer-message`;
const SUGGESTION = `POST ${DRAFT}/suggestion`;
const PREVIEW = "POST /customer-messages/preview";
const SEND = "POST /customer-messages/4/sending";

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

const file: WaitingFile = { id: 7, name: "report.txt", mimeType: "text/plain", size: 10, state: "waiting" };
const attachment: TicketAttachment = { id: 800, name: "internal.pdf", mimeType: "application/pdf", size: 4_000_000, url: "https://odoo.example.com/800", internal: true };
const message: CustomerMessage = { id: 4, version: 1, text: "Hallo Kim", attachmentIds: [], files: [], proposedStage: null, state: "waiting", checkableAt: null, undoable: false, lastChangedByAssistant: false };
const sending: MessageSending = {
  state: "seen-1",
  html: "<p>Hallo Kim</p>",
  recipients: [
    { id: 1, name: "Kim Customer", email: "kim@example.com", delivery: "email" },
    { id: 2, name: "Ben Example", email: "ben@example.com", delivery: "inbox" },
  ],
  attachments: [],
  files: [],
  stage: { current: { id: 1, name: "New" }, options: [{ id: 6, name: "Zur Abnahme" }, { id: 5, name: "Warten" }], proposed: 6, closing: null, openSubtasks: 0 },
};

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer(`GET ${PATH}`, ticket);
  api.answer(`GET ${PATH}/files`, []);
  api.answer(`GET ${PATH}/revisions`, []);
  api.answer(`GET ${PATH}/mcp-calls`, []);
  api.answer(`GET ${PATH}/notes`, []);
  api.answer(`GET ${PATH}/conversation`, { messages: [], attachments: [attachment], isTooLongForAi: false });
  api.answer(`GET ${DRAFT}`, { message });
  api.answer(`POST ${DRAFT}`, message, 201);
  api.answer(SUGGESTION, { text: "Hallo Kim", contradiction: "", feedback: "Which day?", proposedStage: "acceptance" });
  api.answer("PUT /customer-messages/4", { ...message, version: 2, text: "Hallo Kim, fertig" });
  api.answer("DELETE /customer-messages/4?version=1", undefined, 204);
  api.answer("POST /customer-messages/4/files", file, 201);
  api.answer("GET /customer-messages/4/sending", sending);
  api.answer(PREVIEW, { html: "<p>Hallo Kim</p>", forbidden: [] });
  api.answer(SEND, { sent: true, stageProblem: null });
});

// The returned function lets message drafts of the assistant arrive.
function renderPage() {
  const Stub = createRoutesStub([
    { path: "/tickets/:type/:id", Component: TicketPage as never, loader: loadTicketPage as never, HydrateFallback: () => null },
    { path: "/tickets", Component: () => <h1>Tickets</h1> },
  ]);

  const getPage = (newMessages: NewMessage[]) => (
    <NotificationsContext value={{ requests: [], newDraftCount: 0, newMessages, reload: () => undefined }}>
      <ToastProvider>
        <Stub initialEntries={[PATH]} />
      </ToastProvider>
    </NotificationsContext>
  );
  const { rerender } = render(getPage([]));

  return (newMessages: NewMessage[]) => rerender(getPage(newMessages));
}

// The preview changes nothing.
const changes = () => api.requests.filter(({ name }) => !name.startsWith("GET ") && name !== PREVIEW);
const findDialog = async (name: string) => within(await screen.findByRole("dialog", { name }));
const findDraft = async () => within(await screen.findByRole("region", { name: "Message draft" }));

async function openSending() {
  renderPage();
  await userEvent.click((await findDraft()).getByRole("button", { name: "Send …" }));
  const dialog = await findDialog("Send the message to the customer?");
  await dialog.findByText("Kim Customer");

  return dialog;
}

async function openNewMessage(text = "fertig") {
  api.answer(`GET ${DRAFT}`, { message: null });
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: "New message" }));
  const dialog = await findDialog("New message");
  await userEvent.type(dialog.getByRole("textbox", { name: "Text" }), text);

  return dialog;
}

it("creates a draft with the AI and sends nothing", async () => {
  const dialog = await openNewMessage();
  await userEvent.click(dialog.getByRole("button", { name: "Create draft" }));

  const draft = await findDraft();
  expect(draft.getByRole("textbox", { name: "Message" })).toHaveValue("Hallo Kim");
  expect(screen.getByText("Which day?")).toBeInTheDocument();
  expect(changes()).toEqual([
    { name: SUGGESTION, body: { text: "fertig", instruction: "", files: [] } },
    { name: `POST ${DRAFT}`, body: { text: "Hallo Kim", proposedStage: "acceptance" } },
  ]);
  expect(screen.queryByRole("button", { name: "New message" })).not.toBeInTheDocument();
  // The dialog hands the focus over to the draft.
  await waitFor(() => expect(screen.getByRole("region", { name: "Message draft" })).toContainElement(document.activeElement as HTMLElement));
});

it("creates no draft with a contradiction until the author decides", async () => {
  api.answer(SUGGESTION, { text: "Hallo Kim", contradiction: "The note says something else.", feedback: "", proposedStage: null });
  const dialog = await openNewMessage();
  await userEvent.click(dialog.getByRole("button", { name: "Create draft" }));

  expect(await dialog.findByText("The note says something else.")).toBeInTheDocument();
  expect(changes()).toHaveLength(1);
  await userEvent.click(dialog.getByRole("button", { name: "Apply anyway" }));
  await findDraft();
});

it("puts a text of the AI with other formatting into the field", async () => {
  api.answer(SUGGESTION, { text: "# Hallo Kim", contradiction: "", feedback: "", proposedStage: null });
  api.fail(`POST ${DRAFT}`, 422, "message_format");
  const dialog = await openNewMessage();
  await userEvent.click(dialog.getByRole("button", { name: "Create draft" }));

  await waitFor(() => expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("# Hallo Kim"));
  expect(dialog.getByRole("checkbox", { name: "Improve with AI" })).not.toBeChecked();
  expect(dialog.getByRole("alert")).toBeInTheDocument();
});

it("sends exactly what was shown, with the proposed stage", async () => {
  const dialog = await openSending();
  expect(dialog.getByText("kim@example.com")).toBeInTheDocument();
  expect(dialog.getByText("Only in Odoo")).toBeInTheDocument();
  expect(dialog.getByText("Hallo Kim")).toBeInTheDocument();
  expect(dialog.getByRole("radio", { name: "Zur Abnahme" })).toBeChecked();
  expect(changes()).toEqual([]);

  await userEvent.click(dialog.getByRole("button", { name: "Send" }));

  expect(await screen.findByText("Message sent")).toBeInTheDocument();
  expect(changes()).toEqual([{ name: SEND, body: { state: "seen-1", stage: 6 } }]);
  expect(screen.queryByRole("region", { name: "Message draft" })).not.toBeInTheDocument();
  await waitFor(() => expect(screen.getByRole("button", { name: "New message" })).toHaveFocus());
});

it("can keep the stage", async () => {
  const dialog = await openSending();
  await userEvent.click(dialog.getByRole("radio", { name: "New (unchanged)" }));
  await userEvent.click(dialog.getByRole("button", { name: "Send" }));

  await screen.findByText("Message sent");
  expect(changes()).toEqual([{ name: SEND, body: { state: "seen-1", stage: null } }]);
});

it("closes the ticket with the message and warns about open subtasks", async () => {
  const options = [{ id: 6, name: "Zur Abnahme" }, { id: 7, name: "Erledigt" }];
  api.answer("GET /customer-messages/4/sending", { ...sending, stage: { ...sending.stage, options, closing: 7, openSubtasks: 1 } });
  const dialog = await openSending();
  expect(dialog.queryByText(/still open/)).not.toBeInTheDocument();

  await userEvent.click(dialog.getByRole("radio", { name: "Erledigt" }));
  expect(dialog.getByText("1 subtask is still open.")).toBeInTheDocument();
  await userEvent.click(dialog.getByRole("button", { name: "Send" }));

  await screen.findByText("Message sent");
  expect(changes()).toEqual([{ name: SEND, body: { state: "seen-1", stage: 7 } }]);
});

it("saves the text before the dialog opens", async () => {
  renderPage();
  const draft = await findDraft();
  await userEvent.type(draft.getByRole("textbox", { name: "Message" }), ", fertig");
  await userEvent.click(draft.getByRole("button", { name: "Send …" }));

  await findDialog("Send the message to the customer?");
  expect(changes()).toEqual([
    { name: "PUT /customer-messages/4", body: { version: 1, text: "Hallo Kim, fertig", attachmentIds: [], proposedStage: null } },
  ]);
});

it("shows a changed state and needs a new confirmation", async () => {
  const dialog = await openSending();
  await userEvent.click(dialog.getByRole("radio", { name: "Warten" }));
  api.fail(SEND, 409, "message_changed");
  api.answer("GET /customer-messages/4/sending", { ...sending, state: "seen-2", recipients: [{ ...sending.recipients[0], id: 3, name: "Lee Customer" }] });
  await userEvent.click(dialog.getByRole("button", { name: "Send" }));

  expect(await dialog.findByText("Lee Customer")).toBeInTheDocument();
  expect(dialog.getByText(/Check again before sending/)).toBeInTheDocument();
  expect(changes()).toHaveLength(1);

  api.answer(SEND, { sent: true, stageProblem: null });
  await userEvent.click(dialog.getByRole("button", { name: "Send" }));
  await screen.findByText("Message sent");
  expect(changes().at(-1)).toEqual({ name: SEND, body: { state: "seen-2", stage: 5 } });
});

it("cannot send without recipients", async () => {
  api.answer("GET /customer-messages/4/sending", { ...sending, recipients: [] });
  renderPage();
  await userEvent.click((await findDraft()).getByRole("button", { name: "Send …" }));
  const dialog = await findDialog("Send the message to the customer?");

  expect(await dialog.findByText(/Nobody would get the message/)).toBeInTheDocument();
  expect(dialog.getByRole("button", { name: "Send" })).toBeDisabled();
});

it("locks an unclear message and only asks Odoo again", async () => {
  const dialog = await openSending();
  api.fail(SEND, 502, "message_unclear");
  api.answer(`GET ${DRAFT}`, { message: { ...message, state: "unclear", checkableAt: "2026-01-01T00:00:00+00:00" } });
  await userEvent.click(dialog.getByRole("button", { name: "Send" }));

  const draft = await findDraft();
  const check = await draft.findByRole("button", { name: "Check again" });
  expect(draft.getByRole("textbox", { name: "Message" })).toHaveAttribute("readonly");
  expect(draft.queryByRole("button", { name: /Send|Discard/ })).not.toBeInTheDocument();

  api.answer("POST /customer-messages/4/check", { sent: true, stageProblem: "failed" });
  await userEvent.click(check);

  expect(await screen.findByText("The stage could not be changed.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Open in Odoo" })).toHaveAttribute("href", ticket.odooUrl);
  expect(changes().filter(({ name }) => name === SEND)).toHaveLength(1);
});

it("returns to the draft if an unclear message never arrived", async () => {
  api.answer(`GET ${DRAFT}`, { message: { ...message, state: "unclear", checkableAt: "2026-01-01T00:00:00+00:00" } });
  api.answer("POST /customer-messages/4/check", { sent: false, stageProblem: null });
  renderPage();
  const check = await (await findDraft()).findByRole("button", { name: "Check again" });
  await waitFor(() => expect(check).toBeEnabled());
  api.answer(`GET ${DRAFT}`, { message });
  await userEvent.click(check);

  expect(await screen.findByText("The message did not arrive")).toBeInTheDocument();
  expect(await (await findDraft()).findByRole("button", { name: "Send …" })).toBeEnabled();
});

it.each([
  ["Keep my text", "Hallo Kim!", 1],
  ["Load new version", "Other text", 0],
])("resolves a change made elsewhere: %s", async (choice, text, saves) => {
  api.fail("PUT /customer-messages/4", 409, "message_outdated");
  renderPage();
  const draft = await findDraft();
  await userEvent.type(draft.getByRole("textbox", { name: "Message" }), "!");
  api.answer(`GET ${DRAFT}`, { message: { ...message, version: 5, text: "Other text" } });
  await userEvent.click(draft.getByRole("button", { name: "Save" }));
  await draft.findByText(/changed elsewhere/);

  api.answer("PUT /customer-messages/4", { ...message, version: 6, text: "Hallo Kim!" });
  await userEvent.click(draft.getByRole("button", { name: choice }));

  await waitFor(() => expect(draft.queryByText(/changed elsewhere/)).not.toBeInTheDocument());
  await waitFor(() => expect(draft.getByRole("textbox", { name: "Message" })).toHaveValue(text));
  expect(changes().slice(1)).toHaveLength(saves);
  expect(changes().slice(1).map(({ body }) => (body as { version: number }).version)).toEqual(saves ? [5] : []);
});

it("compares a version of the AI before it is saved", async () => {
  api.answer(SUGGESTION, { text: "Hallo Kim, fertig", contradiction: "", feedback: "", proposedStage: "waiting" });
  renderPage();
  await userEvent.click((await findDraft()).getByRole("button", { name: "Improve …" }));
  const dialog = await findDialog("Improve message");
  await userEvent.type(dialog.getByRole("textbox", { name: /Instruction/ }), "kürzer");
  await userEvent.click(dialog.getByRole("button", { name: "Improve" }));

  await userEvent.click(await dialog.findByRole("button", { name: "Apply" }));

  await waitFor(() => expect(changes()).toEqual([
    { name: SUGGESTION, body: { text: "Hallo Kim", instruction: "kürzer", files: [] } },
    { name: "PUT /customer-messages/4", body: { version: 1, text: "Hallo Kim, fertig", attachmentIds: [], proposedStage: "waiting" } },
  ]));
  await waitFor(() => expect(screen.getByRole("region", { name: "Message draft" })).toHaveFocus());
});

it("chooses attachments, marks internal ones and warns about their size", async () => {
  api.answer("PUT /customer-messages/4", { ...message, version: 2, attachmentIds: [800], files: [file] });
  renderPage();
  const draft = await findDraft();
  await userEvent.click(await draft.findByRole("checkbox", { name: /internal\.pdf.*Internal note/ }));
  expect(draft.getByText(/Large mails may not arrive/)).toBeInTheDocument();
  await userEvent.upload(draft.getByLabelText("Files", { selector: "input" }), new File(["x"], "report.txt"));
  expect(await draft.findByText("report.txt")).toBeInTheDocument();
  await userEvent.click(draft.getByRole("button", { name: "Save" }));

  await waitFor(() => expect(draft.getByRole("button", { name: "Save" })).toBeDisabled());
  expect(changes().at(-1)).toEqual({
    name: "PUT /customer-messages/4",
    body: { version: 1, text: "Hallo Kim", attachmentIds: [800], proposedStage: null },
  });
  expect(draft.getByRole("checkbox", { name: /internal\.pdf/ })).toBeChecked();
});

it("drops an attachment Odoo no longer has", async () => {
  api.answer(`GET ${DRAFT}`, { message: { ...message, attachmentIds: [999] } });
  renderPage();
  const draft = await findDraft();
  await draft.findByRole("checkbox", { name: /internal\.pdf/ });
  await userEvent.click(draft.getByRole("button", { name: "Send …" }));

  await findDialog("Send the message to the customer?");
  expect(changes()).toEqual([expect.objectContaining({ body: expect.objectContaining({ attachmentIds: [] }) })]);
});

it("discards a draft after a question", async () => {
  renderPage();
  await userEvent.click((await findDraft()).getByRole("button", { name: "Discard" }));
  await userEvent.click(within(await screen.findByRole("alertdialog", { name: "Discard the message?" })).getByRole("button", { name: "Discard" }));

  await waitFor(() => expect(screen.getByRole("button", { name: "New message" })).toHaveFocus());
  expect(changes().map(({ name }) => name)).toEqual(["DELETE /customer-messages/4?version=1"]);
});

it("asks before unsaved changes of the draft are lost", async () => {
  renderPage();
  await userEvent.type((await findDraft()).getByRole("textbox", { name: "Message" }), "!");
  await userEvent.click(screen.getByRole("link", { name: "Tickets" }));

  const question = within(await screen.findByRole("alertdialog", { name: "Discard your changes?" }));
  await userEvent.click(question.getByRole("button", { name: "Discard" }));
  expect(await screen.findByRole("heading", { name: "Tickets" })).toBeInTheDocument();
});

it("only reads and discards in the archive", async () => {
  api.answer(`GET ${PATH}`, { ...ticket, archived: true });
  renderPage();
  const draft = await findDraft();

  expect(draft.getByRole("textbox", { name: "Message" })).toHaveAttribute("readonly");
  expect(draft.getAllByRole("button").map(({ textContent }) => textContent)).toEqual(["Discard"]);
});

it("shows recipients, preview and stage on the draft, and keeps the chosen stage", async () => {
  renderPage();
  const draft = await findDraft();
  expect(await draft.findByText("kim@example.com")).toBeInTheDocument();
  expect(await draft.findByRole("group", { name: "Preview of the message" })).toHaveTextContent("Hallo Kim");
  expect(draft.getByRole("radio", { name: "Zur Abnahme" })).toBeChecked();

  await userEvent.click(draft.getByRole("radio", { name: "Warten" }));
  await userEvent.click(draft.getByRole("button", { name: "Send …" }));
  const dialog = await findDialog("Send the message to the customer?");
  expect(await dialog.findByRole("radio", { name: "Warten" })).toBeChecked();
  await userEvent.click(dialog.getByRole("button", { name: "Send" }));

  await screen.findByText("Message sent");
  expect(changes()).toEqual([{ name: SEND, body: { state: "seen-1", stage: 5 } }]);
});

it("never turns a stage that is gone into another one", async () => {
  const dialog = await openSending();
  await userEvent.click(dialog.getByRole("radio", { name: "Warten" }));
  api.answer("GET /customer-messages/4/sending", { ...sending, state: "seen-2", stage: { ...sending.stage, options: [{ id: 6, name: "Zur Abnahme" }] } });
  await userEvent.click(dialog.getByRole("button", { name: "Reload" }));

  await waitFor(() => expect(dialog.queryByRole("radio", { name: "Warten" })).not.toBeInTheDocument());
  expect(dialog.getByRole("radio", { name: "New (unchanged)" })).toBeChecked();
});

it("names what keeps the message from being sent", async () => {
  api.answer(PREVIEW, { html: "<h1>Hallo</h1>", forbidden: ["headings"] });
  api.answer("GET /customer-messages/4/sending", { ...sending, recipients: [] });
  renderPage();
  const draft = await findDraft();

  expect(await draft.findByText("A message cannot have: headings.")).toBeInTheDocument();
  expect(await draft.findByText("To send: fix the format, add recipients in Odoo")).toBeInTheDocument();
  expect(draft.getByRole("button", { name: "Send …" })).toBeDisabled();
});

const arrived: NewMessage = { id: 4, ticket: { type: "helpdesk", id: 103, number: "9103", title: "Login fails", group: "Support Alpha" } };
const countDraftLoads = () => api.requests.filter(({ name }) => name === `GET ${DRAFT}`).length;

it("shows a draft of the assistant that arrives while the page is open", async () => {
  api.answer(`GET ${DRAFT}`, { message: null });
  const arrive = renderPage();
  await screen.findByRole("button", { name: "New message" });

  // Of another ticket.
  arrive([{ ...arrived, id: 3, ticket: { ...arrived.ticket, type: "project" } }]);
  expect(countDraftLoads()).toBe(1);

  api.answer(`GET ${DRAFT}`, { message });
  arrive([arrived]);

  expect((await findDraft()).getByRole("textbox", { name: "Message" })).toHaveValue("Hallo Kim");
  expect(countDraftLoads()).toBe(2);
});

it("keeps the text in the open dialog when a draft arrives", async () => {
  api.answer(`GET ${DRAFT}`, { message: null });
  const arrive = renderPage();
  await userEvent.click(await screen.findByRole("button", { name: "New message" }));
  const dialog = await findDialog("New message");
  await userEvent.type(dialog.getByRole("textbox", { name: "Text" }), "fertig");

  api.answer(`GET ${DRAFT}`, { message });
  api.fail(`POST ${DRAFT}`, 409, "message_exists");
  arrive([arrived]);
  await userEvent.click(dialog.getByRole("button", { name: "Create draft" }));

  expect(await dialog.findByRole("alert")).toHaveTextContent("already has a message");
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("fertig");
  expect(countDraftLoads()).toBe(1);

  await userEvent.click(dialog.getByRole("button", { name: "Close" }));
  await userEvent.click(await screen.findByRole("button", { name: "Discard" }));
  await findDraft();
});

it("takes back a change of the assistant", async () => {
  api.answer(`GET ${DRAFT}`, { message: { ...message, version: 2, undoable: true, lastChangedByAssistant: true } });
  api.answer("DELETE /customer-messages/4/assistant-change?version=2", { ...message, version: 3, text: "Before" });
  renderPage();
  const draft = await findDraft();

  await userEvent.click(draft.getByRole("button", { name: "Undo assistant change" }));

  await waitFor(() => expect(draft.getByRole("textbox", { name: "Message" })).toHaveValue("Before"));
  expect(draft.queryByRole("button", { name: "Undo assistant change" })).not.toBeInTheDocument();
  expect(screen.getByRole("region", { name: "Message draft" })).toHaveFocus();
});

it.each([
  ["typed", "!", true],
  ["saved", "", false],
])("asks before an undo loses changes that are %s", async (_, typed, lastChangedByAssistant) => {
  api.answer(`GET ${DRAFT}`, { message: { ...message, version: 2, undoable: true, lastChangedByAssistant } });
  api.answer("DELETE /customer-messages/4/assistant-change?version=2&discardChanges=1", { ...message, version: 3, text: "Before" });
  renderPage();
  const draft = await findDraft();

  if (typed) {
    await userEvent.type(draft.getByRole("textbox", { name: "Message" }), typed);
  }

  await userEvent.click(draft.getByRole("button", { name: "Undo assistant change" }));
  const dialog = within(await screen.findByRole("alertdialog", { name: "Undo the assistant change?" }));
  expect(changes()).toEqual([]);
  await userEvent.click(dialog.getByRole("button", { name: "Undo" }));

  await waitFor(() => expect(draft.getByRole("textbox", { name: "Message" })).toHaveValue("Before"));
});
