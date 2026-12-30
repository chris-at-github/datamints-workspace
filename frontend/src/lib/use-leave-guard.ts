import { useEffect, useRef } from "react";
import { useBlocker } from "react-router";

// Stops leaving the page while there are unsaved changes. The caller asks while the blocker is
// "blocked"; for closing the tab the browser asks with its own text.
export function useLeaveGuard(hasChanges: boolean) {
  const mayLeaveRef = useRef(false);
  const blocker = useBlocker(({ currentLocation, nextLocation }) =>
    hasChanges && !mayLeaveRef.current && currentLocation.pathname !== nextLocation.pathname,
  );

  useEffect(() => {
    if (!hasChanges) {
      return;
    }

    const ask = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener("beforeunload", ask);

    return () => window.removeEventListener("beforeunload", ask);
  }, [hasChanges]);

  return {
    blocker,
    // Everything is saved, although the page does not show it yet.
    allowLeaving() {
      mayLeaveRef.current = true;
    },
  };
}
