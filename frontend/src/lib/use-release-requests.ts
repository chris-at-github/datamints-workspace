import { createContext, useCallback, useContext, useEffect, useEffectEvent, useRef, useState } from "react";
import { createBackgroundTimer } from "./background-timer";
import { loadReleaseRequests, type ReleaseRequest } from "./release-requests";
import { isNotAuthenticated } from "./session";

export const POLL_INTERVAL = 5000;

export type ReleaseRequests = {
  requests: ReleaseRequest[];
  // Loads again at once, e.g. after an answer.
  reload: () => void;
};

// Filled by the parent of all pages that need a login; empty elsewhere, e.g. on the component page.
export const ReleaseRequestsContext = createContext<ReleaseRequests>({ requests: [], reload: () => undefined });

export const useReleaseRequests = () => useContext(ReleaseRequestsContext);

// Asks for new requests as long as the page is open and the user is signed in.
export function usePolledReleaseRequests(onNew: (request: ReleaseRequest) => void): ReleaseRequests {
  const [requests, setRequests] = useState<ReleaseRequest[]>([]);
  const [version, setVersion] = useState(0);
  // Empty until the first answer: what is already open when the page loads is no news.
  const knownIdsRef = useRef<Set<number> | null>(null);
  const handleNew = useEffectEvent(onNew);
  const reload = useCallback(() => setVersion((value) => value + 1), []);

  useEffect(() => {
    let isStopped = false;
    // Requests matter most while the user works in another window.
    const timer = createBackgroundTimer(() => void poll());

    async function poll() {
      try {
        const loaded = await loadReleaseRequests();

        if (!isStopped) {
          const knownIds = knownIdsRef.current;
          knownIdsRef.current = new Set(loaded.map(({ id }) => id));
          loaded.filter(({ id }) => knownIds !== null && !knownIds.has(id)).forEach((request) => handleNew(request));
          // Without a change nothing renders again.
          setRequests((current) => (JSON.stringify(current) === JSON.stringify(loaded) ? current : loaded));
        }
      } catch (error) {
        // The next page the user opens leads to the login.
        if (isNotAuthenticated(error)) {
          return;
        }
      }

      // Only after the answer, so slow answers do not pile up.
      if (!isStopped) {
        timer.start(POLL_INTERVAL);
      }
    }

    void poll();

    return () => {
      isStopped = true;
      timer.stop();
    };
  }, [version]);

  return { requests, reload };
}
