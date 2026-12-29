import { render, screen } from "@testing-library/react";
import { HouseIcon } from "lucide-react";
import { createRoutesStub } from "react-router";
import { expect, it } from "vitest";
import { NavigationButton, NavigationGroup, NavigationLink } from "./Navigation";

it("marks the entry of the current page, also on its sub pages", async () => {
  const Stub = createRoutesStub([
    {
      path: "*",
      Component: () => (
        <NavigationGroup label="General">
          <NavigationLink to="/" icon={HouseIcon} label="Start" />
          <NavigationLink to="/tickets" icon={HouseIcon} label="Tickets" count={2} countLabel="2 items need you" />
        </NavigationGroup>
      ),
    },
  ]);
  render(<Stub initialEntries={["/tickets/7"]} />);

  expect(await screen.findByRole("link", { name: /Tickets/ })).toHaveAttribute("aria-current", "page");
  expect(screen.getByRole("link", { name: "Start" })).not.toHaveAttribute("aria-current");
  expect(screen.getByRole("group", { name: "General" })).toBeInTheDocument();
});

it("marks the chosen entry of a picker", () => {
  render(
    <NavigationGroup label="Personal" variant="picker">
      <NavigationButton icon={HouseIcon} label="Favorites" isCurrent />
      <NavigationButton icon={HouseIcon} label="Projects" isCurrent={false} />
    </NavigationGroup>,
  );

  expect(screen.getByRole("button", { name: "Favorites" })).toHaveAttribute("aria-current", "true");
  expect(screen.getByRole("button", { name: "Projects" })).not.toHaveAttribute("aria-current");
});
