import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import { createFakeApi, profile } from "@/test/fake-api";
import Protected, { clientLoader } from "../protected/protected";
import Settings, { clientAction } from "./settings";

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
  api.answer("GET /me/mcp-token", { exists: false, createdAt: null, lastUsedAt: null });
});

function renderSettings(odooKeyStatus: string, path = "/settings") {
  api.answer("GET /me", { ...profile, odooKeyStatus });
  const Stub = createRoutesStub([
    {
      Component: Protected as never,
      loader: clientLoader,
      HydrateFallback: () => null,
      children: [
        { path: "/", Component: () => <h1>Start</h1> },
        { path: "/settings", Component: Settings, action: clientAction as never },
      ],
    },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[path]} />
    </ToastProvider>,
  );
}

it("stores the first key and shows the new state", async () => {
  renderSettings("missing");
  const input = await screen.findByLabelText("API key");
  expect(screen.queryByRole("button", { name: "Check connection" })).not.toBeInTheDocument();

  api.answer("PUT /me/odoo-key", profile);
  api.answer("GET /me", profile);
  await userEvent.type(input, "new-key{Enter}");

  expect(await screen.findByText("Stored")).toBeInTheDocument();
  expect(await screen.findByText("API key saved")).toBeInTheDocument();
  expect(input).toHaveValue("");
  expect(api.requests).toContainEqual({ name: "PUT /me/odoo-key", body: { apiKey: "new-key" } });
});

it.each([
  ["odoo_key_malformed", "The API key is empty or contains invalid characters."],
  ["odoo_key_rejected", "Odoo rejects this API key."],
  ["odoo_key_of_other_user", "This API key belongs to another user."],
  ["odoo_error", "The API key could not be saved."],
])("explains the error %s", async (code, message) => {
  renderSettings("valid");
  api.fail("PUT /me/odoo-key", 422, code);
  await userEvent.type(await screen.findByLabelText("New API key"), "wrong-key{Enter}");

  expect(await screen.findByRole("alert")).toHaveTextContent(message);
});

it("confirms the connection", async () => {
  renderSettings("valid");
  api.answer("GET /odoo/status", { status: "connected" });
  await userEvent.click(await screen.findByRole("button", { name: "Check connection" }));

  expect(await screen.findByText("Connected to Odoo")).toBeInTheDocument();
});

it("shows that Odoo no longer accepts the key", async () => {
  renderSettings("valid");
  const button = await screen.findByRole("button", { name: "Check connection" });
  api.answer("GET /odoo/status", { status: "key_rejected" });
  api.answer("GET /me", { ...profile, odooKeyStatus: "rejected" });
  await userEvent.click(button);

  expect(await screen.findByRole("alert")).toHaveTextContent("Odoo no longer accepts your API key.");
  await waitFor(() => expect(screen.getByText("Rejected by Odoo")).toBeInTheDocument());
});

it.each([
  ["missing", "Your Odoo API key is missing."],
  ["rejected", "Odoo no longer accepts your API key."],
])("leads from other pages to the settings with a %s key", async (status, text) => {
  renderSettings(status, "/");
  expect(await screen.findByText(text)).toBeInTheDocument();

  await userEvent.click(screen.getByRole("link", { name: "Open settings" }));

  expect(await screen.findByRole("heading", { name: "Settings" })).toBeInTheDocument();
  expect(screen.queryByText(text)).not.toBeInTheDocument();
});

it("shows no notice with a valid key", async () => {
  renderSettings("valid", "/");

  expect(await screen.findByRole("heading", { name: "Start" })).toBeInTheDocument();
  expect(screen.queryByRole("link", { name: "Open settings" })).not.toBeInTheDocument();
});
