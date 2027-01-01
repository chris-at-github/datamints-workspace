import { useEffect, useState } from "react";

// Whether a time has passed; changes by itself when it does.
export function useIsPast(isoString: string | null): boolean {
  const [isPast, setIsPast] = useState(isoString === null);

  useEffect(() => {
    if (isoString === null) {
      return;
    }

    const timer = setTimeout(() => setIsPast(true), Math.max(0, new Date(isoString).getTime() - Date.now()));

    return () => clearTimeout(timer);
  }, [isoString]);

  return isPast;
}
