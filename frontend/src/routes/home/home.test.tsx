import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import Home, { clientLoader } from "./home";

const fetchMock = vi.fn<typeof fetch>();
vi.stubGlobal("fetch", fetchMock);

const answer = (healthy: boolean, database: boolean) =>
  new Response(JSON.stringify({ healthy, database }), { status: healthy ? 200 : 503 });

function renderHome() {
  // The stub passes loaderData like the application, its type does not know the route.
  const Stub = createRoutesStub([{ path: "/", Component: Home as never, loader: clientLoader, HydrateFallback: () => null }]);

  render(<Stub />);
}

afterEach(() => {
  fetchMock.mockReset();
});

it("shows that API and database are available", async () => {
  fetchMock.mockResolvedValue(answer(true, true));
  renderHome();

  expect(await screen.findAllByText("Available")).toHaveLength(2);
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
});

it("shows that only the database is missing", async () => {
  fetchMock.mockResolvedValue(answer(false, false));
  renderHome();

  expect(await screen.findByRole("alert")).toHaveTextContent("The API cannot reach its database.");
  expect(screen.getByText("Available")).toBeInTheDocument();
  expect(screen.getByText("Not reachable")).toBeInTheDocument();
});

it("shows that the API is not reachable and recovers on reload", async () => {
  fetchMock.mockRejectedValueOnce(new TypeError("Failed to fetch"));
  renderHome();

  expect(await screen.findByRole("alert")).toHaveTextContent("The API does not respond.");
  expect(screen.getByText("Unknown")).toBeInTheDocument();

  fetchMock.mockResolvedValue(answer(true, true));
  await userEvent.click(screen.getByRole("button", { name: "Reload" }));

  expect(await screen.findAllByText("Available")).toHaveLength(2);
});
