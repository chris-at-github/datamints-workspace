import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub, useParams } from "react-router";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { ReleaseRequest } from "@/lib/release-requests";
import { POLL_INTERVAL } from "@/lib/use-notifications";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader } from "@/routes/protected/protected";
import Tickets, { clientLoader as ticketsLoader } from "@/routes/tickets/tickets";
import { NotificationNotice } from "@/modules/NotificationNotice/NotificationNotice";
import { ReleaseRequests } from "./ReleaseRequests";

const task = { type: "project", id: 8797, number: "8797", title: "Relaunch", group: "Website" } as const;
const helpdeskTicket = { type: "helpdesk", id: 7001, number: "8797", title: "Excel export fails", group: "Support" } as const;
const request: ReleaseRequest = { id: 3, number: "8797", createdAt: "2026-12-01T09:00:00+01:00", tickets: [task] };

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /me", profile);
  api.answer("GET /notifications", { requests: [request], drafts: [], messages: [] });
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

function ShownTicket() {
  const { type, id } = useParams();

  return <p>{`Page of ${type} ${id}`}</p>;
}

function renderRequests(path = "/") {
  const Stub = createRoutesStub([
    {
      Component: Protected as never,
      loader: clientLoader,
      HydrateFallback: () => null,
      children: [
        { path: "/", Component: ReleaseRequests },
        { path: "/tickets", Component: Tickets as never, loader: ticketsLoader },
        { path: "/tickets/drafts/:id", Component: () => <p>Draft page</p> },
        { path: "/tickets/:type/:id", Component: ShownTicket },
      ],
    },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[path]} />
    </ToastProvider>,
  );
}

const countPolls = () => api.requests.filter(({ name }) => name === "GET /notifications").length;

it("releases the ticket Claude asks for", async () => {
  api.answer("POST /release-requests/3/release", undefined, 204);
  renderRequests();
  expect(await screen.findByText("Relaunch")).toBeInTheDocument();
  expect(within(screen.getByRole("navigation")).getByLabelText("1 request of Claude")).toHaveTextContent("1");

  api.answer("GET /notifications", { requests: [], drafts: [], messages: [] });
  await userEvent.click(screen.getByRole("button", { name: "Release 8797" }));

  await waitFor(() => expect(screen.queryByText("Relaunch")).not.toBeInTheDocument());
  expect(api.requests).toContainEqual({ name: "POST /release-requests/3/release", body: { type: "project", id: 8797 } });
  expect(screen.getByText("Released for Claude")).toBeInTheDocument();
});

it("rejects a request", async () => {
  api.answer("POST /release-requests/3/rejection", undefined, 204);
  renderRequests();
  const reject = await screen.findByRole("button", { name: "Reject 8797" });

  api.answer("GET /notifications", { requests: [], drafts: [], messages: [] });
  await userEvent.click(reject);

  await waitFor(() => expect(screen.queryByText("Relaunch")).not.toBeInTheDocument());
  expect(screen.getByText("Rejected")).toBeInTheDocument();
  expect(document.body).not.toHaveFocus();
});

it("lets the user choose if two tickets share the number", async () => {
  api.answer("GET /notifications", { requests: [{ ...request, tickets: [task, helpdeskTicket] }], drafts: [], messages: [] });
  api.answer("POST /release-requests/3/release", undefined, 204);
  renderRequests();
  const release = await screen.findByRole("button", { name: "Release 8797" });
  expect(release).toBeDisabled();

  await userEvent.click(screen.getByRole("radio", { name: /Excel export fails/ }));
  await userEvent.click(release);

  expect(api.requests).toContainEqual({ name: "POST /release-requests/3/release", body: { type: "helpdesk", id: 7001 } });
});

it("removes a request that was already answered", async () => {
  api.fail("POST /release-requests/3/release", 404, "release_request_not_found");
  renderRequests();
  const release = await screen.findByRole("button", { name: "Release 8797" });

  api.answer("GET /notifications", { requests: [], drafts: [], messages: [] });
  await userEvent.click(release);

  expect(await screen.findByText("The request has expired or was already answered.")).toBeInTheDocument();
  await waitFor(() => expect(screen.queryByText("Relaunch")).not.toBeInTheDocument());
});

it("asks again until the login has ended", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  api.answer("GET /notifications", { requests: [], drafts: [], messages: [] });
  renderRequests();
  await waitFor(() => expect(countPolls()).toBe(1));

  // An error does not end it.
  api.fail("GET /notifications", 500, "broken");
  await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL));
  expect(countPolls()).toBe(2);

  api.answer("GET /notifications", { requests: [request], drafts: [], messages: [] });
  await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL));
  expect(screen.getByText("Relaunch")).toBeInTheDocument();

  api.fail("GET /notifications", 401, "not_authenticated");
  await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL));
  const count = countPolls();
  await act(() => vi.advanceTimersByTimeAsync(3 * POLL_INTERVAL));
  expect(countPolls()).toBe(count);
});

// Records what the browser would show.
function stubNotifications(permission: NotificationPermission) {
  const shown: { title: string; options: NotificationOptions; onclick?: () => void; close: () => void }[] = [];

  class FakeNotification {
    static permission = permission;
    static requestPermission = vi.fn(async () => {
      FakeNotification.permission = "granted";

      return FakeNotification.permission;
    });
    onclick?: () => void;
    close = vi.fn();

    constructor(
      readonly title: string,
      readonly options: NotificationOptions,
    ) {
      shown.push(this);
    }
  }

  vi.stubGlobal("Notification", FakeNotification);

  return { shown, requestPermission: FakeNotification.requestPermission };
}

it("notifies once about a new request, not about the ones that were open before", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { shown } = stubNotifications("granted");
  renderRequests();
  await screen.findByText("Relaunch");
  expect(shown).toHaveLength(0);

  api.answer("GET /notifications", { requests: [{ ...request, id: 4, number: "5218", tickets: [helpdeskTicket] }, request], drafts: [], messages: [] });
  await act(() => vi.advanceTimersByTimeAsync(2 * POLL_INTERVAL));

  expect(shown).toHaveLength(1);
  expect(shown[0].title).toBe("Claude asks for 5218");
  expect(shown[0].options).toEqual({ body: "Excel export fails", tag: "release-request-4" });
});

it("notifies about a new draft, updates the open list and opens the draft with a click", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { shown } = stubNotifications("granted");
  api.answer("GET /notifications", { requests: [], drafts: [{ id: 7, title: "Known" }], messages: [] });
  api.answer("GET /tickets", { tickets: [], drafts: [], refreshError: null });
  renderRequests("/tickets");
  await screen.findByText("No tickets in your list.");
  const countLists = () => api.requests.filter(({ name }) => name === "GET /tickets").length;
  expect(countLists()).toBe(1);

  const draft = { id: 8, title: "Login fails", state: "open", target: null, parent: null, archived: false, byAssistant: true, lastActivityAt: "2026-12-01T09:00:00+01:00" };
  api.answer("GET /notifications", { requests: [], drafts: [{ id: 8, title: "Login fails" }, { id: 7, title: "Known" }], messages: [] });
  api.answer("GET /tickets", { tickets: [], drafts: [draft], refreshError: null });
  await act(() => vi.advanceTimersByTimeAsync(3 * POLL_INTERVAL));

  expect(screen.getByText("Login fails")).toBeInTheDocument();
  expect(countLists()).toBe(2);
  expect(shown.map(({ title, options }) => [title, options])).toEqual([["New draft", { body: "Login fails", tag: "draft-8" }]]);

  await act(async () => shown[0].onclick?.());
  expect(await screen.findByText("Draft page")).toBeInTheDocument();
});

it("notifies once about a new message draft, updates the open list and opens the ticket with a click", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { shown } = stubNotifications("granted");
  const known = { id: 4, ticket: task };
  api.answer("GET /notifications", { requests: [], drafts: [], messages: [known] });
  api.answer("GET /tickets", { tickets: [], drafts: [], refreshError: null });
  renderRequests("/tickets");
  await screen.findByText("No tickets in your list.");

  api.answer("GET /notifications", { requests: [], drafts: [], messages: [{ id: 5, ticket: helpdeskTicket }, known] });
  await act(() => vi.advanceTimersByTimeAsync(3 * POLL_INTERVAL));

  expect(shown.map(({ title, options }) => [title, options])).toEqual([["New message draft", { body: "Excel export fails", tag: "message-5" }]]);
  expect(api.requests.filter(({ name }) => name === "GET /tickets")).toHaveLength(2);

  await act(async () => shown[0].onclick?.());
  expect(await screen.findByText("Page of helpdesk 7001")).toBeInTheDocument();
});

it("shows no notification without the permission", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { shown } = stubNotifications("denied");
  renderRequests();
  await screen.findByText("Relaunch");

  api.answer("GET /notifications", { requests: [{ ...request, id: 4 }], drafts: [], messages: [] });
  await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL));

  expect(shown).toHaveLength(0);
});

it("asks users of Claude for the permission with a click", async () => {
  const { requestPermission } = stubNotifications("default");
  api.answer("GET /me/mcp-token", { exists: true, createdAt: null, lastUsedAt: null });
  render(<NotificationNotice />);
  const button = await screen.findByRole("button", { name: "Enable notifications" });
  expect(requestPermission).not.toHaveBeenCalled();

  await userEvent.click(button);

  await waitFor(() => expect(button).not.toBeInTheDocument());
  expect(requestPermission).toHaveBeenCalledOnce();
});

it("does not ask users without a token", async () => {
  stubNotifications("default");
  api.answer("GET /me/mcp-token", { exists: false, createdAt: null, lastUsedAt: null });
  render(<NotificationNotice />);
  await waitFor(() => expect(api.requests).toHaveLength(1));

  expect(screen.queryByRole("button")).not.toBeInTheDocument();
});
