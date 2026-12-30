import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import { createFakeApi } from "@/test/fake-api";
import { ClaudeToken } from "./ClaudeToken";

const missing = { exists: false, createdAt: null, lastUsedAt: null };
const active = { exists: true, createdAt: "2026-12-01T09:00:00+01:00", lastUsedAt: null };
const created = { token: "dmw_secret", command: "claude mcp add workspace dmw_secret" };

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
});

const renderToken = () =>
  render(
    <ToastProvider>
      <ClaudeToken />
    </ToastProvider>,
  );

it("creates a token and copies the command", async () => {
  const user = userEvent.setup();
  api.answer("GET /me/mcp-token", missing);
  api.answer("POST /me/mcp-token", created, 201);
  renderToken();
  const create = await screen.findByRole("button", { name: "Create token" });
  expect(screen.getByText("Missing")).toBeInTheDocument();

  api.answer("GET /me/mcp-token", active);
  await user.click(create);
  expect(await screen.findByLabelText("Token")).toHaveValue("dmw_secret");
  expect(screen.getByLabelText("Command for the terminal")).toHaveValue(created.command);
  expect(await screen.findByText("Never")).toBeInTheDocument();

  await user.click(screen.getByRole("button", { name: "Copy command for the terminal" }));
  expect(await screen.findByText("Copied")).toBeInTheDocument();
  expect(await navigator.clipboard.readText()).toBe(created.command);
});

it("asks before it replaces the token", async () => {
  api.answer("GET /me/mcp-token", active);
  api.answer("POST /me/mcp-token", created, 201);
  renderToken();
  await userEvent.click(await screen.findByRole("button", { name: "Replace token" }));
  expect(api.requests.map(({ name }) => name)).not.toContain("POST /me/mcp-token");

  await userEvent.click(await screen.findByRole("button", { name: "Replace" }));

  expect(await screen.findByLabelText("Token")).toHaveValue("dmw_secret");
});

it("revokes the token", async () => {
  api.answer("GET /me/mcp-token", active);
  api.answer("DELETE /me/mcp-token", undefined, 204);
  renderToken();
  await userEvent.click(await screen.findByRole("button", { name: "Revoke" }));

  api.answer("GET /me/mcp-token", missing);
  await userEvent.click(await screen.findByRole("button", { name: "Revoke" }));

  expect(await screen.findByRole("button", { name: "Create token" })).toBeInTheDocument();
  expect(screen.getByText("Token revoked")).toBeInTheDocument();
});

it("tells when the token could not be created", async () => {
  api.answer("GET /me/mcp-token", missing);
  api.fail("POST /me/mcp-token", 500, "broken");
  renderToken();
  await userEvent.click(await screen.findByRole("button", { name: "Create token" }));

  expect(await screen.findByRole("alert")).toHaveTextContent("The token could not be loaded or changed.");
  await waitFor(() => expect(screen.getByRole("button", { name: "Create token" })).toBeEnabled());
});
