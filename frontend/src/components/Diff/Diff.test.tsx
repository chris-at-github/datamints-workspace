import { render, screen } from "@testing-library/react";
import { expect, it } from "vitest";
import { Diff } from "./Diff";

it("marks what was added and removed", () => {
  render(<Diff before="The old header stays" after="The new header stays" />);

  expect(screen.getByRole("deletion")).toHaveTextContent("old");
  expect(screen.getByRole("insertion")).toHaveTextContent("new");
});

it("shows each version on its own side", () => {
  render(<Diff before="The old header stays" after="The new header stays" headings={{ before: "In Odoo", after: "Your text" }} />);

  expect(screen.getByText("In Odoo").nextSibling).toHaveTextContent("The old header stays");
  expect(screen.getByText("Your text").nextSibling).toHaveTextContent("The new header stays");
  expect(screen.getAllByRole("mark").map(({ textContent }) => textContent)).toEqual(["old", "new"]);
  expect(screen.queryByRole("deletion")).not.toBeInTheDocument();
});

it("names hidden lines", () => {
  render(<Diff before={"1\n2\n3\n4\n5"} after={"1\n2\n3\n4\n5\n6"} />);

  expect(screen.getByText("3 unchanged lines")).toBeInTheDocument();
});
