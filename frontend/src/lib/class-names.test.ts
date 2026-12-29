import { describe, expect, it } from "vitest";
import { mergeClassName, mergeStateClassName } from "./class-names";

describe("mergeClassName", () => {
  it("joins the names and skips empty values", () => {
    expect(mergeClassName("button", undefined, "", "wide")).toBe("button wide");
  });

  it("returns an empty string without any name", () => {
    expect(mergeClassName(undefined)).toBe("");
  });
});

describe("mergeStateClassName", () => {
  it("merges a plain class name", () => {
    expect(mergeStateClassName("tab", "wide")).toBe("tab wide");
  });

  it("evaluates a function with the state of the component", () => {
    const className = mergeStateClassName("tab", (state: { active: boolean }) => (state.active ? "current" : undefined));

    expect(typeof className).toBe("function");
    expect((className as (state: { active: boolean }) => string)({ active: true })).toBe("tab current");
    expect((className as (state: { active: boolean }) => string)({ active: false })).toBe("tab");
  });
});
