import { ApiError, apiRequest } from "./api";

// Answer of GET /api/me and POST /api/login.
export type Profile = {
  id: number;
  name: string;
  // Read from Odoo with the API key, so it is missing until a key is stored.
  email: string | null;
  language: string | null;
  timeZone: string | null;
  // "rejected": Odoo no longer accepts the key, e.g. because it has expired.
  odooKeyStatus: "missing" | "valid" | "rejected";
  // False if this instance may only read from Odoo.
  odooWritingEnabled: boolean;
};

// State of the history entry of the login page. It is not part of the URL, so a link cannot set it
// and lead to a foreign site after the login.
export type LoginState = {
  returnTo: string;
  isExpired: boolean;
};

// Whether the user was signed in since the page was loaded: tells an expired session from a missing one.
let wasSignedIn = false;

export function hasSessionExpired(): boolean {
  return wasSignedIn;
}

export function isNotAuthenticated(error: unknown): boolean {
  return error instanceof ApiError && error.code === "not_authenticated";
}

// The signed-in user; fails with "not_authenticated" without a login.
export async function loadProfile(): Promise<Profile> {
  const profile = await apiRequest<Profile>("/me");
  wasSignedIn = true;

  return profile;
}

export async function signIn(username: string, password: string): Promise<void> {
  await apiRequest<Profile>("/login", { method: "POST", body: { username, password } });
}

export async function signOut(): Promise<void> {
  try {
    await apiRequest("/logout", { method: "POST" });
  } catch (error) {
    // The session has already ended.
    if (!isNotAuthenticated(error)) {
      throw error;
    }
  }

  wasSignedIn = false;
}
