import { beforeEach, expect, it, vi } from "vitest";
import { hasSessionExpired, loadProfile, signOut } from "./session";

const fetchMock = vi.fn<typeof fetch>();
vi.stubGlobal("fetch", fetchMock);

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status });
const notAuthenticated = () => json({ code: "not_authenticated" }, 401);

beforeEach(async () => {
  fetchMock.mockReset().mockResolvedValueOnce(new Response(null, { status: 204 }));
  await signOut();
});

it("does not take a missing session for an expired one", async () => {
  fetchMock.mockResolvedValue(notAuthenticated());

  await expect(loadProfile()).rejects.toMatchObject({ code: "not_authenticated" });
  expect(hasSessionExpired()).toBe(false);
});

it("remembers that the user was signed in until the sign-out", async () => {
  fetchMock.mockResolvedValueOnce(json({ id: 1 }));
  await loadProfile();
  expect(hasSessionExpired()).toBe(true);

  fetchMock.mockResolvedValueOnce(new Response(null, { status: 204 }));
  await signOut();
  expect(hasSessionExpired()).toBe(false);
});

it("signs out if the session has already ended", async () => {
  fetchMock.mockResolvedValue(notAuthenticated());

  await expect(signOut()).resolves.toBeUndefined();
});

it("reports a failed sign-out", async () => {
  fetchMock.mockRejectedValue(new TypeError("Failed to fetch"));

  await expect(signOut()).rejects.toMatchObject({ name: "ApiUnreachableError" });
});
