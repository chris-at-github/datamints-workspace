import { useEffect, useEffectEvent, useState } from "react";

export type LoadState<T> = {
  // undefined while loading or after an error.
  data: T | undefined;
  // The reason of a failure. Turn it into a text while rendering: what errorMessage() throws again,
  // e.g. a missing login, then reaches the error boundary of the page.
  error: unknown;
  // Loads again; the current data stays until the answer is there.
  reload: () => void;
};

type Result<T> = { key: string; data?: T; error?: unknown };

// Loads data that does not belong to a route, e.g. inside a dialog. A new key loads again after the
// delay in ms and drops the answer of the old one; without a key nothing is loaded.
export function useLoad<T>(key: string | null, load: () => Promise<T>, delay = 0): LoadState<T> {
  const [version, setVersion] = useState(0);
  const [result, setResult] = useState<Result<T> | null>(null);
  // Reads the current function without loading again, only a new key does that.
  const runLoad = useEffectEvent(load);

  useEffect(() => {
    if (key === null) {
      return;
    }

    let isOutdated = false;
    const timer = setTimeout(() => {
      runLoad().then(
        (data) => !isOutdated && setResult({ key, data }),
        (error: unknown) => !isOutdated && setResult({ key, error }),
      );
    }, delay);

    return () => {
      isOutdated = true;
      clearTimeout(timer);
    };
  }, [key, version, delay]);

  const current = result?.key === key ? result : null;

  return { data: current?.data, error: current?.error, reload: () => setVersion((value) => value + 1) };
}
