import { expect, it } from "vitest";
import { formatFileSize } from "./file-size";

it.each([
  [0, "0 B"],
  [1023, "1023 B"],
  [1024, "1 KB"],
  [421_900, "412 KB"],
  [1024 * 1024 - 1, "1.0 MB"],
  [1_572_864, "1.5 MB"],
])("formats %i bytes as %s", (bytes, text) => {
  expect(formatFileSize(bytes)).toBe(text);
});
