import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub, Link } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import { apiRequest } from "@/lib/api";
import { createFakeApi, profile } from "@/test/fake-api";
import Login, { clientAction as loginAction, clientLoader as loginLoader } from "../login/login";
import Protected, { clientLoader, ErrorBoundary, shouldRevalidate } from "./protected";

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
});

// The login and the protected route as in src/routes.ts, with two simple pages.
function renderApp(path: string) {
  const Stub = createRoutesStub([
    { path: "/login", Component: Login, loader: loginLoader, action: loginAction as never, HydrateFallback: () => null },
    {
      Component: Protected as never,
      ErrorBoundary: ErrorBoundary as never,
      loader: clientLoader,
      shouldRevalidate,
      HydrateFallback: () => null,
      children: [
        {
          path: "/",
          Component: () => (
            <>
              <Link to="/list?page=2">Open list</Link>
              <Link to="/public-data">Open public data</Link>
            </>
          ),
        },
        { path: "/public-data", Component: () => <h1>Public data</h1> },
        { path: "/list", Component: () => <h1>List</h1>, loader: () => apiRequest("/list") },
      ],
    },
  ]);

  render(
    <ToastProvider>
      <Stub initialEntries={[path]} />
    </ToastProvider>,
  );
}

async function signIn() {
  const user = userEvent.setup();
  await user.type(await screen.findByLabelText("Odoo user name"), "anna");
  await user.type(screen.getByLabelText("Password"), "secret{Enter}");
}

it("leads to the login and afterwards back to the requested page", async () => {
  renderApp("/list?page=2");

  expect(await screen.findByRole("heading", { name: "Sign in to Workspace" })).toBeInTheDocument();
  expect(screen.queryByText("Your session has expired.")).not.toBeInTheDocument();

  api.answer("POST /login", profile);
  api.answer("GET /me", profile);
  api.answer("GET /list", []);
  await signIn();

  expect(await screen.findByRole("heading", { name: "List" })).toBeInTheDocument();
  expect(api.requests).toContainEqual({ name: "POST /login", body: { username: "anna", password: "secret" } });
});

it.each(["Open list", "Open public data"])("tells that the session has expired after \"%s\"", async (name) => {
  api.answer("GET /me", profile);
  renderApp("/");
  const link = await screen.findByRole("link", { name });

  api.fail("GET /me", 401, "not_authenticated");
  await userEvent.click(link);

  expect(await screen.findByText("Your session has expired.")).toBeInTheDocument();
});

it("does not show the login to a signed-in user", async () => {
  api.answer("GET /me", profile);
  renderApp("/login");

  expect(await screen.findByRole("link", { name: "Open list" })).toBeInTheDocument();
});

it.each([
  ["invalid_credentials", 401, "The user name or the password is wrong."],
  ["external_user", 403, "Portal users cannot sign in."],
  ["two_factor_not_supported", 403, "Accounts with two-factor authentication are not supported."],
  ["too_many_attempts", 429, "Too many failed attempts. Try again in a minute."],
  ["odoo_unreachable", 503, "Odoo does not respond. Try again in a moment."],
  ["odoo_error", 502, "The sign-in failed. Try again later."],
])("explains the login error %s and keeps the input", async (code, status, message) => {
  api.fail("POST /login", status, code);
  renderApp("/login");
  await signIn();

  expect(await screen.findByRole("alert")).toHaveTextContent(message);
  expect(screen.getByLabelText("Odoo user name")).toHaveValue("anna");
});

it("shows the error page for other errors", async () => {
  api.answer("GET /me", profile);
  api.fail("GET /list", 500, "broken");
  renderApp("/list");

  expect(await screen.findByRole("heading", { name: "Something went wrong" })).toBeInTheDocument();
});

it("tells on every page that the instance may not write to Odoo", async () => {
  api.answer("GET /me", { ...profile, odooWritingEnabled: false });
  renderApp("/public-data");

  expect(await screen.findByText("Writing to Odoo is switched off.")).toBeInTheDocument();
});
