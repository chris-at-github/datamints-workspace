import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRoutesStub } from "react-router";
import { XIcon } from "lucide-react";
import { expect, it, vi } from "vitest";
import { Button } from ".";

it("cannot be used while its action runs", async () => {
  const onClick = vi.fn();
  render(
    <>
      <Button isLoading onClick={onClick}>
        Send
      </Button>
      <Button.Icon icon={XIcon} aria-label="Reject" isLoading onClick={onClick} />
    </>,
  );

  await userEvent.click(screen.getByRole("button", { name: "Send" }));
  await userEvent.click(screen.getByRole("button", { name: "Reject" }));

  expect(onClick).not.toHaveBeenCalled();
});

it("stays a real link in the look of a button", async () => {
  const Stub = createRoutesStub([{ path: "/", Component: () => <Button.Link to="/new">New</Button.Link> }]);
  render(<Stub />);

  expect(await screen.findByRole("link", { name: "New" })).toHaveAttribute("href", "/new");
});
