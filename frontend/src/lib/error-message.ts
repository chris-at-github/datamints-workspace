import { ApiError, ApiUnreachableError } from "./api";
import { isNotAuthenticated } from "./session";

// The text for a failed action, chosen by the stable code of the error. Everything the page cannot
// explain is thrown again: a missing login leads to the login page, a bug to the error page.
export function errorMessage(error: unknown, messages: Record<string, string>, fallback: string): string {
  if (error instanceof ApiUnreachableError) {
    return "The API does not respond. Try again in a moment.";
  }

  if (!(error instanceof ApiError) || isNotAuthenticated(error)) {
    throw error;
  }

  return messages[error.code ?? ""] ?? fallback;
}
