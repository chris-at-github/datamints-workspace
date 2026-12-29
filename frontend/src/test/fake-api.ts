import { vi } from "vitest";

type Answer = { status?: number; body?: unknown };

// Answers requests by method and path, e.g. "GET /me". Other requests get the 401 of a missing login.
export function createFakeApi() {
  const answers = new Map<string, Answer>();
  const requests: { name: string; body: unknown }[] = [];

  vi.stubGlobal("fetch", async (url: string, init: RequestInit) => {
    const name = `${init.method} ${url.replace(/^\/api/, "")}`;
    requests.push({ name, body: typeof init.body === "string" ? JSON.parse(init.body) : undefined });
    const { status = 200, body } = answers.get(name) ?? { status: 401, body: { code: "not_authenticated" } };

    return new Response(status === 204 ? null : JSON.stringify(body), { status });
  });

  return {
    requests,
    answer: (name: string, body: unknown, status?: number) => answers.set(name, { body, status }),
    fail: (name: string, status: number, code: string) => answers.set(name, { body: { status, code }, status }),
  };
}

export const profile = {
  id: 1,
  name: "Anna Example",
  email: "anna@example.com",
  language: "de_DE",
  timeZone: "Europe/Berlin",
  odooKeyStatus: "valid",
};
