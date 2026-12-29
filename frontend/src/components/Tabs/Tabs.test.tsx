import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it } from "vitest";
import { Tabs } from ".";

it("moves with the arrow keys and shows the panel on Enter", async () => {
  const user = userEvent.setup();
  render(
    <Tabs defaultValue="all">
      <Tabs.List aria-label="Filter">
        <Tabs.Tab value="all">All</Tabs.Tab>
        <Tabs.Tab value="active">Active</Tabs.Tab>
      </Tabs.List>
      <Tabs.Panel value="all">All entries</Tabs.Panel>
      <Tabs.Panel value="active">Active entries</Tabs.Panel>
    </Tabs>,
  );

  await user.tab();
  expect(screen.getByRole("tab", { name: "All" })).toHaveFocus();
  await user.keyboard("{ArrowRight}");
  await waitFor(() => expect(screen.getByRole("tab", { name: "Active" })).toHaveFocus());
  expect(screen.getByText("All entries")).toBeInTheDocument();
  await user.keyboard("{Enter}");

  expect(await screen.findByText("Active entries")).toBeInTheDocument();
  expect(screen.queryByText("All entries")).not.toBeInTheDocument();
});
