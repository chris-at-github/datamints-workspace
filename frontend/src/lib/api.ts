// Client of the REST API. The browser sends the session cookie by itself, because the frontend
// and the API share a domain.

// An error the API answered with, as Problem Details (RFC 9457).
export class ApiError extends Error {
  readonly name = "ApiError";

  constructor(
    readonly status: number,
    // Stable name of an expected error, e.g. "invalid_credentials"; missing for general errors like 404.
    readonly code: string | undefined,
    message: string,
  ) {
    super(message);
  }
}

// No answer of the API: no connection, a timeout or an error page of a server in front of it.
export class ApiUnreachableError extends Error {
  readonly name = "ApiUnreachableError";

  constructor(options?: ErrorOptions) {
    super("The API is not reachable.", options);
  }
}

export type ApiRequestOptions = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  // Sent as JSON, except for form data with files.
  body?: unknown;
  signal?: AbortSignal;
  // Error statuses that carry a normal body, e.g. 503 of /api/health.
  acceptedStatuses?: number[];
};

// Sends a request below /api and returns the JSON body, undefined for an empty answer (204).
// The caller names the type of the body, it is not checked at runtime.
export async function apiRequest<Body>(
  path: `/${string}`,
  { method = "GET", body, signal, acceptedStatuses = [] }: ApiRequestOptions = {},
): Promise<Body> {
  const headers = new Headers({ Accept: "application/json" });

  // The browser names the type of form data itself, together with its boundary.
  const isForm = body instanceof FormData;

  if (body !== undefined && !isForm) {
    headers.set("Content-Type", "application/json");
  }

  try {
    const response = await fetch(`/api${path}`, {
      method,
      headers,
      body: body === undefined || isForm ? body : JSON.stringify(body),
      signal,
    });

    if (response.status === 204) {
      return undefined as Body;
    }

    // Fails for an answer that does not come from the API, e.g. an HTML error page.
    const content: unknown = await response.json();

    if (!response.ok && !acceptedStatuses.includes(response.status)) {
      throw toApiError(response.status, content);
    }

    return content as Body;
  } catch (error) {
    // The caller cancelled the request itself.
    if (error instanceof ApiError || (error instanceof DOMException && error.name === "AbortError")) {
      throw error;
    }

    throw new ApiUnreachableError({ cause: error });
  }
}

function toApiError(status: number, content: unknown): ApiError {
  const problem = typeof content === "object" && content !== null ? (content as Record<string, unknown>) : {};

  return new ApiError(
    status,
    typeof problem.code === "string" ? problem.code : undefined,
    typeof problem.detail === "string" ? problem.detail : `The API answered with status ${status}.`,
  );
}
