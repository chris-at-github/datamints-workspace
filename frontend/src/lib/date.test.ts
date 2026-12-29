import { describe, expect, it } from "vitest";
import {
  formatDate,
  formatDayDateTime,
  formatDayLabel,
  formatRelativeTime,
  parseDay,
  subtractDays,
} from "./date";

// Local time without a zone, so the tests do not depend on the time zone of the machine.
const NOW = new Date(2026, 11, 4, 18, 30);
const iso = (...parts: [number, number, number, number, number]) => new Date(...parts).toISOString();

describe("days", () => {
  it("keeps the local day at midnight", () => {
    expect(formatDate(parseDay("2026-12-04"))).toBe("2026-12-04");
    expect(formatDate(new Date(2026, 0, 1, 0, 5))).toBe("2026-01-01");
  });

  it("formats a day with its weekday", () => {
    expect(formatDayLabel("2026-12-04")).toBe("Fri 04.12.2026");
  });

  it("subtracts days across a month without changing the given date", () => {
    const date = parseDay("2026-12-01");

    expect(formatDate(subtractDays(date, 2))).toBe("2026-11-29");
    expect(formatDate(date)).toBe("2026-12-01");
  });
});

describe("formatDayDateTime", () => {
  it.each([
    [iso(2026, 11, 4, 9, 2), "Today, 09:02"],
    [iso(2026, 11, 3, 23, 59), "Yesterday, 23:59"],
    [iso(2026, 10, 30, 15, 24), "30.11.2026, 15:24"],
  ])("formats %s", (isoString, expected) => {
    expect(formatDayDateTime(isoString, NOW)).toBe(expected);
  });
});

describe("formatRelativeTime", () => {
  it.each([
    [iso(2026, 11, 4, 18, 30), "just now"],
    [iso(2026, 11, 4, 18, 26), "4 min ago"],
    [iso(2026, 11, 4, 15, 30), "3 h ago"],
    [iso(2026, 11, 3, 18, 30), "yesterday"],
    [iso(2026, 10, 29, 18, 30), "5 days ago"],
  ])("formats %s", (isoString, expected) => {
    expect(formatRelativeTime(isoString, NOW)).toBe(expected);
  });
});
