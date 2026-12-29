import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { beforeEach, expect, it } from "vitest";
import { ToastProvider } from "@/components/Toast/Toast";
import { createFakeApi } from "@/test/fake-api";
import { UserMenu } from "./UserMenu";

let api: ReturnType<typeof createFakeApi>;

beforeEach(() => {
  api = createFakeApi();
});

async function openMenu() {
  const Stub = createRoutesStub([
    { path: "/", Component: () => <UserMenu name="Anna Example" /> },
    { path: "/login", Component: () => <h1>Login</h1> },
    { path: "/settings", Component: () => <h1>Settings page</h1> },
  ]);

  render(
    <ToastProvider>
      <Stub />
    </ToastProvider>,
  );
  await userEvent.click(await screen.findByRole("button", { name: "Anna Example" }));
}

it("leads to the settings", async () => {
  await openMenu();
  await userEvent.click(await screen.findByRole("menuitem", { name: "Settings" }));

  expect(await screen.findByRole("heading", { name: "Settings page" })).toBeInTheDocument();
});

it("signs out and leads to the login", async () => {
  api.answer("POST /logout", undefined, 204);
  await openMenu();
  await userEvent.click(await screen.findByRole("menuitem", { name: "Sign out" }));

  expect(await screen.findByRole("heading", { name: "Login" })).toBeInTheDocument();
  expect(api.requests).toEqual([{ name: "POST /logout", body: undefined }]);
});

it("stays on the page if the sign-out fails", async () => {
  api.fail("POST /logout", 500, "broken");
  await openMenu();
  await userEvent.click(await screen.findByRole("menuitem", { name: "Sign out" }));

  expect(await screen.findByText("The sign-out failed")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Anna Example" })).toBeInTheDocument();
});
