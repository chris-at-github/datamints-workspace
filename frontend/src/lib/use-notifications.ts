import { createContext, useCallback, useContext, useEffect, useEffectEvent, useRef, useState } from "react";
import { createBackgroundTimer } from "./background-timer";
import { loadNotifications, type NewDraft, type Notifications } from "./notifications";
import type { ReleaseRequest } from "./release-requests";
import { isNotAuthenticated } from "./session";

export const POLL_INTERVAL = 5000;

export type NotificationState = {
  requests: ReleaseRequest[];
  // How many drafts arrived since the page was loaded.
  newDraftCount: number;
  // Loads again at once, e.g. after an answer.
  reload: () => void;
};

// Filled by the parent of all pages that need a login; empty elsewhere, e.g. on the component page.
export const NotificationsContext = createContext<NotificationState>({
  requests: [],
  newDraftCount: 0,
  reload: () => undefined,
});

export const useNotifications = () => useContext(NotificationsContext);

type Handlers = {
  onRequest: (request: ReleaseRequest) => void;
  onDraft: (draft: NewDraft) => void;
};

// Without an earlier answer nothing is new: what exists when the page loads is no news.
function findNew<T extends { id: number }>(known: T[] | undefined, loaded: T[]): T[] {
  return known ? loaded.filter(({ id }) => !known.some((item) => item.id === id)) : [];
}

// Asks for news as long as the page is open and the user is signed in.
export function usePolledNotifications({ onRequest, onDraft }: Handlers): NotificationState {
  const [requests, setRequests] = useState<ReleaseRequest[]>([]);
  const [newDraftCount, setNewDraftCount] = useState(0);
  const [version, setVersion] = useState(0);
  const knownRef = useRef<Notifications | null>(null);
  const handleRequest = useEffectEvent(onRequest);
  const handleDraft = useEffectEvent(onDraft);
  const reload = useCallback(() => setVersion((value) => value + 1), []);

  useEffect(() => {
    let isStopped = false;
    // News matter most while the user works in another window.
    const timer = createBackgroundTimer(() => void poll());

    async function poll() {
      try {
        const loaded = await loadNotifications();

        if (!isStopped) {
          const newRequests = findNew(knownRef.current?.requests, loaded.requests);
          const newDrafts = findNew(knownRef.current?.drafts, loaded.drafts);
          knownRef.current = loaded;
          newRequests.forEach((request) => handleRequest(request));
          newDrafts.forEach((draft) => handleDraft(draft));
          setNewDraftCount((count) => count + newDrafts.length);
          // Without a change nothing renders again.
          setRequests((current) =>
            JSON.stringify(current) === JSON.stringify(loaded.requests) ? current : loaded.requests,
          );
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

  return { requests, newDraftCount, reload };
}
