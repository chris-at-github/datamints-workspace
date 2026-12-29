import { render, screen } from "@testing-library/react";
import { expect, it } from "vitest";
import { Field } from ".";

it("names and describes the control by label, hint and error", async () => {
  render(
    <Field invalid>
      <Field.Label>Ticket number</Field.Label>
      <Field.Hint>For example O-8797</Field.Hint>
      <Field.Control />
      <Field.Error match>Unknown ticket.</Field.Error>
    </Field>,
  );

  const control = await screen.findByRole("textbox", { name: "Ticket number" });

  expect(control).toBeInvalid();
  expect(control).toHaveAccessibleDescription(/For example O-8797.*Unknown ticket\./);
});

it("labels a select", async () => {
  render(
    <Field>
      <Field.Label>Project</Field.Label>
      <Field.Select defaultValue="b">
        <option value="a">A</option>
        <option value="b">B</option>
      </Field.Select>
    </Field>,
  );

  expect(await screen.findByRole("combobox", { name: "Project" })).toHaveValue("b");
});
