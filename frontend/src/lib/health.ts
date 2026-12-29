import { apiRequest } from "./api";

// Answer of GET /api/health.
export type HealthStatus = {
  healthy: boolean;
  database: boolean;
};

const TIMEOUT = 5000;

// The state of the API, or null if it does not give a usable answer.
export async function loadHealth(): Promise<HealthStatus | null> {
  try {
    return await apiRequest<HealthStatus>("/health", { acceptedStatuses: [503], signal: AbortSignal.timeout(TIMEOUT) });
  } catch {
    return null;
  }
}
