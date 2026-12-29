import { afterEach, describe, expect, it, vi } from "vitest";
import { ApiError, apiRequest, ApiUnreachableError } from "./api";

const fetchMock = vi.fn<typeof fetch>();
vi.stubGlobal("fetch", fetchMock);

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status });

afterEach(() => {
  fetchMock.mockReset();
});

describe("apiRequest", () => {
  it("returns the JSON body", async () => {
    fetchMock.mockResolvedValue(json({ id: 7 }));

    await expect(apiRequest("/me")).resolves.toEqual({ id: 7 });
    expect(fetchMock).toHaveBeenCalledWith("/api/me", expect.objectContaining({ method: "GET", body: undefined }));
  });

  it("sends a body as JSON", async () => {
    fetchMock.mockResolvedValue(json({}));

    await apiRequest("/login", { method: "POST", body: { username: "anna" } });

    const [, init] = fetchMock.mock.calls[0];
    expect(init?.body).toBe('{"username":"anna"}');
    expect(new Headers(init?.headers).get("Content-Type")).toBe("application/json");
  });

  it("sends form data unchanged and leaves its type to the browser", async () => {
    fetchMock.mockResolvedValue(json({}));
    const body = new FormData();

    await apiRequest("/files", { method: "POST", body });

    const [, init] = fetchMock.mock.calls[0];
    expect(init?.body).toBe(body);
    expect(new Headers(init?.headers).has("Content-Type")).toBe(false);
  });

  it("returns undefined for an empty answer", async () => {
    fetchMock.mockResolvedValue(new Response(null, { status: 204 }));

    await expect(apiRequest("/logout", { method: "POST" })).resolves.toBeUndefined();
  });

  it("throws Problem Details with their stable code", async () => {
    fetchMock.mockResolvedValue(json({ status: 401, code: "invalid_credentials", detail: "Wrong password." }, 401));

    const error = await apiRequest("/login").catch((reason: unknown) => reason);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 401, code: "invalid_credentials", message: "Wrong password." });
  });

  it("throws a general error without a code", async () => {
    fetchMock.mockResolvedValue(json({ status: 404 }, 404));

    await expect(apiRequest("/unknown")).rejects.toMatchObject({ status: 404, code: undefined });
  });

  it("returns the body of an accepted error status", async () => {
    fetchMock.mockResolvedValue(json({ healthy: false }, 503));

    await expect(apiRequest("/health", { acceptedStatuses: [503] })).resolves.toEqual({ healthy: false });
  });

  it.each([
    ["the connection fails", () => fetchMock.mockRejectedValue(new TypeError("Failed to fetch"))],
    ["the request times out", () => fetchMock.mockRejectedValue(new DOMException("Timed out", "TimeoutError"))],
    ["another server answers", () => fetchMock.mockResolvedValue(new Response("<h1>Bad Gateway</h1>", { status: 502 }))],
  ])("reports the API as unreachable if %s", async (_, prepare) => {
    prepare();

    await expect(apiRequest("/me")).rejects.toBeInstanceOf(ApiUnreachableError);
  });

  it("passes on that the caller cancelled the request", async () => {
    fetchMock.mockRejectedValue(new DOMException("Aborted", "AbortError"));

    await expect(apiRequest("/me")).rejects.toMatchObject({ name: "AbortError" });
  });
});
