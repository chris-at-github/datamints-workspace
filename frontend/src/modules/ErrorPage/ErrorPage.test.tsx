import { render, screen } from "@testing-library/react";
import { createRoutesStub } from "react-router";
import { expect, it } from "vitest";
import { ApiUnreachableError } from "@/lib/api";
import { ErrorPage } from "./ErrorPage";

function renderError(error: unknown) {
  const Stub = createRoutesStub([{ path: "/", Component: () => <ErrorPage error={error} /> }]);

  render(<Stub />);
}

it("leads from an unknown path back to the start page", async () => {
  renderError({ status: 404, statusText: "Not Found", internal: true, data: null });

  expect(await screen.findByRole("heading", { name: "Page not found" })).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Go to the start page" })).toHaveAttribute("href", "/");
});

it("names an unreachable API", async () => {
  renderError(new ApiUnreachableError());

  expect(await screen.findByRole("alert")).toHaveTextContent("The API does not respond.");
});

it("does not show details of an unexpected error", async () => {
  renderError(new Error("secret internals"));

  expect(await screen.findByRole("alert")).toHaveTextContent("The page could not be shown.");
  expect(screen.queryByText(/secret internals/)).not.toBeInTheDocument();
});
