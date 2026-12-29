import { expect, it } from "vitest";
import { ApiError, ApiUnreachableError } from "./api";
import { errorMessage } from "./error-message";

const messages = { external_user: "Portal users cannot sign in." };

it("chooses the text by the code", () => {
  expect(errorMessage(new ApiError(403, "external_user", "…"), messages, "Failed.")).toBe("Portal users cannot sign in.");
});

it.each(["odoo_error", undefined])("uses the fallback for the code %s", (code) => {
  expect(errorMessage(new ApiError(502, code, "internal detail"), messages, "Failed.")).toBe("Failed.");
});

it("names an unreachable API", () => {
  expect(errorMessage(new ApiUnreachableError(), messages, "Failed.")).toMatch("The API does not respond.");
});

it.each([new ApiError(401, "not_authenticated", "…"), new TypeError("bug")])("throws %s again", (error) => {
  expect(() => errorMessage(error, messages, "Failed.")).toThrow(error);
});
