import { useEffect, useRef, useState } from "react";
import { useBlocker } from "react-router";

// Everything on the page with unsaved changes, e.g. a draft behind an open dialog. React Router only
// asks the latest blocker, so each one knows about the others.
const changed = new Set<symbol>();

// Stops leaving the page while there are unsaved changes. The caller asks while the blocker is
// "blocked"; for closing the tab the browser asks with its own text.
export function useLeaveGuard(hasChanges: boolean) {
  const mayLeaveRef = useRef(false);
  const [id] = useState(() => Symbol("leave-guard"));
  const blocker = useBlocker(({ currentLocation, nextLocation }) =>
    (hasChanges || changed.size > 0) && !mayLeaveRef.current && currentLocation.pathname !== nextLocation.pathname,
  );

  useEffect(() => {
    if (!hasChanges) {
      return;
    }

    const ask = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener("beforeunload", ask);
    changed.add(id);

    return () => {
      window.removeEventListener("beforeunload", ask);
      changed.delete(id);
    };
  }, [hasChanges, id]);

  return {
    blocker,
    // Everything is saved, although the page does not show it yet.
    allowLeaving() {
      mayLeaveRef.current = true;
    },
  };
}
