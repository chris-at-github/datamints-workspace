import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import type { ReleaseRequest } from "@/lib/release-requests";
import { POLL_INTERVAL } from "@/lib/use-release-requests";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader } from "@/routes/protected/protected";
import { NotificationNotice } from "@/modules/NotificationNotice/NotificationNotice";
import { ReleaseRequests } from "./ReleaseRequests";

const task = { type: "project", id: 8797, number: "8797", title: "Relaunch", group: "Website" } as const;
const helpdeskTicket = { type: "helpdesk", id: 7001, number: "8797", title: "Excel export fails", group: "Support" } as const;
const request: ReleaseRequest = { id: 3, number: "8797", createdAt: "2026-12-01T09:00:00+01:00", tickets: [task] };

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /me", profile);
  api.answer("GET /release-requests", [request]);
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

function renderRequests() {
  const Stub = createRoutesStub([
    {
      Component: Protected as never,
      loader: clientLoader,
      HydrateFallback: () => null,
      children: [{ path: "/", Component: ReleaseRequests }],
    },
  ]);

  render(
    <ToastProvider>
      <Stub />
    </ToastProvider>,
  );
}

const countPolls = () => api.requests.filter(({ name }) => name === "GET /release-requests").length;

it("releases the ticket Claude asks for", async () => {
  api.answer("POST /release-requests/3/release", undefined, 204);
  renderRequests();
  expect(await screen.findByText("Relaunch")).toBeInTheDocument();
  expect(within(screen.getByRole("navigation")).getByLabelText("1 request of Claude")).toHaveTextContent("1");

  api.answer("GET /release-requests", []);
  await userEvent.click(screen.getByRole("button", { name: "Release 8797" }));

  await waitFor(() => expect(screen.queryByText("Relaunch")).not.toBeInTheDocument());
  expect(api.requests).toContainEqual({ name: "POST /release-requests/3/release", body: { type: "project", id: 8797 } });
  expect(screen.getByText("Released for Claude")).toBeInTheDocument();
});

it("rejects a request", async () => {
  api.answer("POST /release-requests/3/rejection", undefined, 204);
  renderRequests();
  const reject = await screen.findByRole("button", { name: "Reject 8797" });

  api.answer("GET /release-requests", []);
  await userEvent.click(reject);

  await waitFor(() => expect(screen.queryByText("Relaunch")).not.toBeInTheDocument());
  expect(screen.getByText("Rejected")).toBeInTheDocument();
  expect(document.body).not.toHaveFocus();
});

it("lets the user choose if two tickets share the number", async () => {
  api.answer("GET /release-requests", [{ ...request, tickets: [task, helpdeskTicket] }]);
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

  api.answer("GET /release-requests", []);
  await userEvent.click(release);

  expect(await screen.findByText("The request has expired or was already answered.")).toBeInTheDocument();
  await waitFor(() => expect(screen.queryByText("Relaunch")).not.toBeInTheDocument());
});

it("asks again until the login has ended", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  api.answer("GET /release-requests", []);
  renderRequests();
  await waitFor(() => expect(countPolls()).toBe(1));

  // An error does not end it.
  api.fail("GET /release-requests", 500, "broken");
  await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL));
  expect(countPolls()).toBe(2);

  api.answer("GET /release-requests", [request]);
  await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL));
  expect(screen.getByText("Relaunch")).toBeInTheDocument();

  api.fail("GET /release-requests", 401, "not_authenticated");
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

  api.answer("GET /release-requests", [{ ...request, id: 4, number: "5218", tickets: [helpdeskTicket] }, request]);
  await act(() => vi.advanceTimersByTimeAsync(2 * POLL_INTERVAL));

  expect(shown).toHaveLength(1);
  expect(shown[0].title).toBe("Claude asks for 5218");
  expect(shown[0].options).toEqual({ body: "Excel export fails", tag: "release-request-4" });
});

it("shows no notification without the permission", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  const { shown } = stubNotifications("denied");
  renderRequests();
  await screen.findByText("Relaunch");

  api.answer("GET /release-requests", [{ ...request, id: 4 }]);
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
