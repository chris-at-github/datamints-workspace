import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { WaitingFile } from "@/lib/ticket-files";
import type { UnpostedNote } from "@/lib/ticket-notes";
import type { TicketText } from "@/lib/ticket-texts";
import type { TicketDetails, TicketMessage } from "@/lib/tickets";
import { createFakeApi } from "@/test/fake-api";
import TicketPage, { clientLoader as loadTicketPage } from "./ticket";

const PATH = "/tickets/helpdesk/103";
const TEXT = `${PATH}/messages/501/text`;
const SUGGESTION = `POST ${PATH}/notes/suggestion`;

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

const ownNote: TicketMessage = {
  id: 501,
  date: "2026-12-01T09:00:00+01:00",
  author: "Anna Example",
  internal: true,
  html: "<p>Checked the log</p>",
  attachments: ["error.log"],
  editable: true,
  byAssistant: false,
};

const file: WaitingFile = { id: 7, name: "error.log", mimeType: "text/plain", size: 10, state: "waiting" };
const unposted: UnpostedNote = { id: 4, text: "Waiting note", state: "waiting", createdAt: "2026-12-01T09:00:00+01:00", files: [file], byAssistant: false };
const loaded: TicketText = { text: "Checked the log", hash: "note-1", losses: [] };

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer(`GET ${PATH}`, ticket);
  api.answer(`GET ${PATH}/files`, []);
  api.answer(`GET ${PATH}/revisions`, []);
  api.answer(`GET ${PATH}/mcp-calls`, []);
  api.answer(`GET ${PATH}/conversation`, { messages: [ownNote, { ...ownNote, id: 502, author: "Ben", editable: false }], attachments: [], isTooLongForAi: false });
  api.answer(`GET ${PATH}/notes`, []);
  api.answer(`GET ${PATH}/customer-message`, { message: null });
  api.answer(`POST ${PATH}/notes`, { id: 4 }, 201);
  api.answer("POST /ticket-notes/4/files", file, 201);
  api.answer("POST /ticket-notes/4/posting", undefined, 204);
  api.answer("PUT /ticket-notes/4", undefined, 204);
  api.answer("DELETE /ticket-notes/4", undefined, 204);
  api.answer("DELETE /ticket-files/7", undefined, 204);
  api.answer(`GET ${TEXT}`, loaded);
  api.answer(`PATCH ${TEXT}`, undefined, 204);
  api.answer(SUGGESTION, { text: "The log is checked.", contradiction: "", feedback: "" });
});

function renderPage() {
  const Stub = createRoutesStub([
    { path: "/tickets/:type/:id", Component: TicketPage as never, loader: loadTicketPage as never, HydrateFallback: () => null },
    { path: "/tickets", Component: () => <h1>Tickets</h1> },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[PATH]} />
    </ToastProvider>,
  );
}

const changes = () => api.requests.filter(({ name }) => !name.startsWith("GET "));
const findDialog = async (name: string) => within(await screen.findByRole("dialog", { name }));
const createFile = (name: string) => new File(["Some notes"], name);

// Without the AI, which has its own tests.
async function openNewNote({ text = "log checked", ai = false } = {}) {
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: "New note" }));
  const dialog = await findDialog("New note");
  await userEvent.type(dialog.getByRole("textbox", { name: "Text" }), text);

  if (!ai) {
    await userEvent.click(dialog.getByRole("checkbox", { name: "Improve with AI" }));
  }

  return dialog;
}

async function openEdit(text: string, ai = false) {
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: /^Edit note/ }));
  const dialog = await findDialog("Edit note");
  const note = await dialog.findByRole("textbox", { name: "Text" });

  await userEvent.clear(note);
  await userEvent.type(note, text);

  if (!ai) {
    await userEvent.click(dialog.getByRole("checkbox", { name: "Improve with AI" }));
  }

  return dialog;
}

async function runIntoConflict() {
  const dialog = await openEdit("Checked twice");
  api.fail(`PATCH ${TEXT}`, 409, "note_changed");
  api.answer(`GET ${TEXT}`, { text: "Changed in the meantime", hash: "note-2", losses: [] });
  await userEvent.click(dialog.getByRole("button", { name: "Save" }));

  return findDialog("Changed in Odoo");
}

it("posts a note with files and returns to the page", async () => {
  const dialog = await openNewNote();
  await userEvent.upload(dialog.getByLabelText("Files", { selector: "input" }), [createFile("error.log"), createFile("wrong.log")]);
  await userEvent.click(dialog.getByRole("button", { name: "Remove wrong.log" }));
  expect(changes()).toEqual([]);

  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes()).toEqual([
    { name: `POST ${PATH}/notes`, body: { text: "log checked" } },
    { name: "POST /ticket-notes/4/files", body: "error.log" },
    { name: "POST /ticket-notes/4/posting", body: undefined },
  ]);
  await waitFor(() => expect(screen.queryByRole("dialog", { name: "New note" })).not.toBeInTheDocument());
  await waitFor(() => expect(screen.getByRole("button", { name: "New note" })).toHaveFocus());
});

it("needs a text and improves it by default", async () => {
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: "New note" }));
  const dialog = await findDialog("New note");

  await waitFor(() => expect(dialog.getByRole("textbox", { name: "Text" })).toHaveFocus());
  expect(dialog.getByRole("button", { name: "Post" })).toBeDisabled();
  expect(dialog.getByRole("checkbox", { name: "Improve with AI" })).toBeChecked();
  expect(changes()).toEqual([]);
});

it("does not post while a file is refused", async () => {
  api.fail("POST /ticket-notes/4/files", 422, "file_content_mismatch");
  const dialog = await openNewNote();
  await userEvent.upload(dialog.getByLabelText("Files", { selector: "input" }), createFile("error.log"));
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await dialog.findByText("error.log: The content does not match the file extension.")).toBeInTheDocument();
  expect(changes().map(({ name }) => name)).not.toContain("POST /ticket-notes/4/posting");

  await userEvent.click(dialog.getByRole("button", { name: "Remove error.log" }));
  await userEvent.type(dialog.getByRole("textbox", { name: "Text" }), " again");
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  // The stored note is continued.
  expect(changes().slice(-2)).toEqual([
    { name: "PUT /ticket-notes/4", body: { text: "log checked again" } },
    { name: "POST /ticket-notes/4/posting", body: undefined },
  ]);
});

it("only tries again after a lost answer", async () => {
  api.fail("POST /ticket-notes/4/posting", 502, "note_unclear");
  const dialog = await openNewNote();
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await dialog.findByText(/it is not posted twice/)).toBeInTheDocument();
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveAttribute("readonly");
  expect(dialog.getByRole("button", { name: "Add files" })).toHaveAttribute("aria-disabled", "true");

  api.answer("POST /ticket-notes/4/posting", undefined, 204);
  await userEvent.click(dialog.getByRole("button", { name: "Retry" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes().map(({ name }) => name)).toEqual([
    `POST ${PATH}/notes`,
    "POST /ticket-notes/4/posting",
    "POST /ticket-notes/4/posting",
  ]);
});

it("continues a note Odoo refused", async () => {
  api.answer(`GET ${PATH}/notes`, [unposted]);
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: /^Open note/ }));
  const dialog = await findDialog("Note");
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("Waiting note");
  expect(dialog.getByText("error.log")).toBeInTheDocument();

  api.answer(`GET ${PATH}/notes`, []);
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  // Unchanged text and stored files are not sent again.
  expect(changes().map(({ name }) => name)).toEqual(["POST /ticket-notes/4/posting"]);
  await waitFor(() => expect(screen.queryByText("Waiting note")).not.toBeInTheDocument());
  await waitFor(() => expect(screen.getByRole("button", { name: "New note" })).toHaveFocus());
});

it("discards a note after a question", async () => {
  api.answer(`GET ${PATH}/notes`, [unposted]);
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: /^Discard note/ }));
  const question = within(await screen.findByRole("alertdialog", { name: "Discard the note?" }));
  api.answer(`GET ${PATH}/notes`, []);
  await userEvent.click(question.getByRole("button", { name: "Discard" }));

  await waitFor(() => expect(screen.queryByText("Waiting note")).not.toBeInTheDocument());
  expect(changes().map(({ name }) => name)).toEqual(["DELETE /ticket-notes/4"]);
});

it("marks notes Claude wrote", async () => {
  api.answer(`GET ${PATH}/conversation`, { messages: [{ ...ownNote, byAssistant: true }, { ...ownNote, id: 502 }], attachments: [], isTooLongForAi: false });
  api.answer(`GET ${PATH}/notes`, [{ ...unposted, state: "unclear", byAssistant: true }]);
  renderPage();

  const [marked, other] = await screen.findAllByRole("article");
  expect(within(marked).getByText("Claude")).toBeInTheDocument();
  expect(within(other).queryByText("Claude")).not.toBeInTheDocument();
  const { parentElement: state } = await screen.findByText("Not confirmed");
  expect(within(state!).getByText("Claude")).toBeInTheDocument();
});

it("offers only what is possible for an unclear note or an archived ticket", async () => {
  api.answer(`GET ${PATH}`, { ...ticket, archived: true });
  api.answer(`GET ${PATH}/notes`, [{ ...unposted, state: "unclear" }]);
  renderPage();

  expect(await screen.findByText("Not confirmed")).toBeInTheDocument();
  expect(await screen.findAllByRole("article")).toHaveLength(2);
  expect(screen.queryByRole("button", { name: /note/i })).not.toBeInTheDocument();
});

it("asks before a started note is lost, Escape only closes the question", async () => {
  const dialog = await openNewNote();
  await userEvent.keyboard("{Escape}");
  const question = () => screen.queryByRole("alertdialog", { name: "Discard your changes?" });
  await waitFor(() => expect(question()).toBeInTheDocument());

  await userEvent.keyboard("{Escape}");
  await waitFor(() => expect(question()).not.toBeInTheDocument());
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("log checked");

  await userEvent.click(dialog.getByRole("button", { name: "Close" }));
  await userEvent.click(within(await screen.findByRole("alertdialog")).getByRole("button", { name: "Discard" }));
  await waitFor(() => expect(screen.queryByRole("dialog")).not.toBeInTheDocument());
  expect(changes()).toEqual([]);
});

it("closes an empty note without a question", async () => {
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: "New note" }));
  await findDialog("New note");
  await userEvent.keyboard("{Escape}");

  await waitFor(() => expect(screen.queryByRole("dialog")).not.toBeInTheDocument());
  expect(screen.queryByRole("alertdialog")).not.toBeInTheDocument();
});

it("improves and posts the note with one click", async () => {
  api.answer(SUGGESTION, { text: "The log is checked.", contradiction: "", feedback: "Which log?" });
  const dialog = await openNewNote({ ai: true });
  await userEvent.upload(dialog.getByLabelText("Files", { selector: "input" }), createFile("error.log"));
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes()).toEqual([
    { name: SUGGESTION, body: { text: "log checked", instruction: "", files: ["error.log"] } },
    { name: `POST ${PATH}/notes`, body: { text: "The log is checked." } },
    { name: "POST /ticket-notes/4/files", body: "error.log" },
    { name: "POST /ticket-notes/4/posting", body: undefined },
  ]);

  await userEvent.click(await screen.findByRole("button", { name: "Close the hint of the AI" }));
  expect(screen.queryByText("Which log?")).not.toBeInTheDocument();
  expect(screen.getByRole("button", { name: "New note" })).toHaveFocus();
});

it("posts nothing with a contradiction until the author decides", async () => {
  api.answer(SUGGESTION, { text: "The log is checked.", contradiction: "Ben says it is not.", feedback: "" });
  const dialog = await openNewNote({ ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await dialog.findByText("Ben says it is not.")).toBeInTheDocument();
  expect(dialog.getByRole("textbox", { name: "Version of the AI" })).toHaveValue("The log is checked.");
  expect(changes()).toHaveLength(1);

  // An adapted text leads to another run.
  await userEvent.click(dialog.getByRole("button", { name: "Back" }));
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveFocus();
  await userEvent.type(dialog.getByRole("textbox", { name: "Text" }), " today");
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  await userEvent.click(await dialog.findByRole("button", { name: "Apply anyway" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes().filter(({ name }) => name === SUGGESTION)).toHaveLength(2);
});

it("does not improve a note again if only Odoo fails", async () => {
  api.answer(SUGGESTION, { text: "The log is checked.", contradiction: "Ben says it is not.", feedback: "" });
  api.fail("POST /ticket-notes/4/posting", 503, "odoo_unavailable");
  const dialog = await openNewNote({ ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  await userEvent.click(await dialog.findByRole("button", { name: "Apply anyway" }));
  await userEvent.click(await dialog.findByRole("button", { name: "Retry" }));
  await waitFor(() => expect(changes().filter(({ name }) => name === "POST /ticket-notes/4/posting")).toHaveLength(2));

  api.answer("POST /ticket-notes/4/posting", undefined, 204);
  await userEvent.click(await dialog.findByRole("button", { name: "Retry" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes().filter(({ name }) => name === SUGGESTION || name === `POST ${PATH}/notes`)).toHaveLength(2);
});

it("keeps the text if the AI fails, and posts it without the AI", async () => {
  api.fail(SUGGESTION, 503, "ai_unavailable");
  const dialog = await openNewNote({ ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  expect(await dialog.findByText("The AI does not respond. Try again in a moment.")).toBeInTheDocument();

  await userEvent.click(dialog.getByRole("checkbox", { name: "Improve with AI" }));
  await userEvent.click(dialog.getByRole("button", { name: "Retry" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes()[1]).toEqual({ name: `POST ${PATH}/notes`, body: { text: "log checked" } });
});

it("changes an own note with one click", async () => {
  const dialog = await openEdit("checked twice", true);
  await userEvent.click(dialog.getByRole("button", { name: "Save" }));

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes()).toEqual([
    { name: SUGGESTION, body: { text: "checked twice", instruction: "", files: ["error.log"], message: 501 } },
    { name: `PATCH ${TEXT}`, body: { text: "The log is checked.", hash: "note-1", acceptFormattingLoss: false } },
  ]);
  await waitFor(() => expect(screen.queryByRole("dialog", { name: "Edit note" })).not.toBeInTheDocument());
  await waitFor(() => expect(screen.getByRole("button", { name: /^Edit note/ })).toHaveFocus());
});

it("asks before a changed note loses formatting", async () => {
  api.answer(`GET ${TEXT}`, { ...loaded, losses: ["underline"] });
  const dialog = await openEdit("Checked twice");
  await userEvent.click(dialog.getByRole("button", { name: "Save" }));

  const comparison = await findDialog("Save changes?");
  expect(comparison.getByText("Lost formatting: underlined text.")).toBeInTheDocument();
  expect(changes()).toEqual([]);
  await userEvent.click(comparison.getByRole("button", { name: "Save" }));

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes()[0].body).toMatchObject({ acceptFormattingLoss: true });
});

it("overwrites a newer version only after showing it", async () => {
  const conflict = await runIntoConflict();
  // At most two dialogs.
  expect(screen.getAllByRole("dialog", { hidden: true })).toHaveLength(2);
  expect(conflict.getByText(/meantime/)).toBeInTheDocument();

  api.answer(`PATCH ${TEXT}`, undefined, 204);
  await userEvent.click(conflict.getByRole("button", { name: "Overwrite" }));

  expect(await screen.findByText("Saved in Odoo")).toBeInTheDocument();
  expect(changes().at(-1)?.body).toMatchObject({ text: "Checked twice", hash: "note-2" });
});

it("takes over the newer version", async () => {
  const conflict = await runIntoConflict();
  await userEvent.click(conflict.getByRole("button", { name: "Reload" }));

  const dialog = await findDialog("Edit note");
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveValue("Changed in the meantime");
  expect(dialog.getByRole("button", { name: "Save" })).toBeDisabled();
});

it("edits a note that is too long only in Odoo", async () => {
  api.answer(`GET ${TEXT}`, { ...loaded, text: null });
  renderPage();
  await userEvent.click(await screen.findByRole("button", { name: /^Edit note/ }));

  const dialog = await findDialog("Edit note");
  expect(await dialog.findByText("The note is too long to be edited here.")).toBeInTheDocument();
  expect(dialog.queryByRole("textbox")).not.toBeInTheDocument();
});

const stage = { current: { id: 1, name: "New" }, options: [{ id: 5, name: "Warten" }, { id: 6, name: "Zur Abnahme" }], proposed: 5, closing: null, openSubtasks: 0 };

it("shows the stage before a second click posts the note", async () => {
  api.answer(SUGGESTION, { text: "Waiting for Kim.", contradiction: "", feedback: "", stage });
  api.answer("POST /ticket-notes/4/posting", { stageProblem: "changed_meanwhile" });
  const dialog = await openNewNote({ ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await dialog.findByRole("radio", { name: "Warten" })).toBeChecked();
  expect(dialog.getByRole("textbox", { name: "Version of the AI" })).toHaveValue("Waiting for Kim.");
  expect(changes()).toHaveLength(1);
  await userEvent.click(dialog.getByRole("radio", { name: "Zur Abnahme" }));
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await screen.findByText(/stage was changed in Odoo meanwhile/)).toBeInTheDocument();
  expect(changes().at(-1)).toEqual({ name: "POST /ticket-notes/4/posting", body: { stage: { id: 6, seen: 1 } } });
  expect(changes().filter(({ name }) => name === SUGGESTION)).toHaveLength(1);
});

it("stops before it closes the ticket and names open subtasks", async () => {
  const closing = { ...stage, options: [...stage.options, { id: 7, name: "Erledigt" }], proposed: 7, closing: 7, openSubtasks: 2 };
  api.answer(SUGGESTION, { text: "All done.", contradiction: "", feedback: "", stage: closing });
  api.answer("POST /ticket-notes/4/posting", { stageProblem: null });
  const dialog = await openNewNote({ text: "alles fertig", ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await dialog.findByRole("radio", { name: "Erledigt" })).toBeChecked();
  expect(dialog.getByText("2 subtasks are still open.")).toBeInTheDocument();
  expect(changes()).toHaveLength(1);

  await userEvent.click(dialog.getByRole("radio", { name: "New (unchanged)" }));
  expect(dialog.queryByText(/still open/)).not.toBeInTheDocument();
  await userEvent.click(dialog.getByRole("radio", { name: "Erledigt" }));
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  await screen.findByText("Note posted in Odoo");
  expect(changes().at(-1)).toEqual({ name: "POST /ticket-notes/4/posting", body: { stage: { id: 7, seen: 1 } } });
});

it("opens a closed ticket again", async () => {
  const reopening = { current: { id: 7, name: "Erledigt" }, options: [{ id: 4, name: "In Bearbeitung" }], proposed: 4, closing: null, openSubtasks: 0 };
  api.answer(SUGGESTION, { text: "Kim found a bug.", contradiction: "", feedback: "", stage: reopening });
  api.answer("POST /ticket-notes/4/posting", { stageProblem: null });
  const dialog = await openNewNote({ text: "geht weiter", ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await dialog.findByRole("radio", { name: "In Bearbeitung" })).toBeChecked();
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  await screen.findByText("Note posted in Odoo");
  expect(changes().at(-1)).toEqual({ name: "POST /ticket-notes/4/posting", body: { stage: { id: 4, seen: 7 } } });
});

it("posts without the stage, or goes back to the text", async () => {
  api.answer(SUGGESTION, { text: "Waiting for Kim.", contradiction: "", feedback: "", stage });
  const dialog = await openNewNote({ ai: true });
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  await userEvent.click(await dialog.findByRole("button", { name: "Back" }));
  expect(dialog.getByRole("textbox", { name: "Text" })).toHaveFocus();

  await userEvent.click(dialog.getByRole("button", { name: "Post" }));
  await userEvent.click(await dialog.findByRole("radio", { name: "New (unchanged)" }));
  await userEvent.click(dialog.getByRole("button", { name: "Post" }));

  expect(await screen.findByText("Note posted in Odoo")).toBeInTheDocument();
  expect(changes().at(-1)).toEqual({ name: "POST /ticket-notes/4/posting", body: undefined });
});
