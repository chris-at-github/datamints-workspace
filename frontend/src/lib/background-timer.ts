export type BackgroundTimer = {
  // Calls once after the time, like setTimeout().
  start: (delay: number) => void;
  // Ends the timer for good.
  stop: () => void;
};

// Browsers slow down the timers of hidden tabs to about one per minute, but not the ones of a worker.
// Without a worker it is a normal timer.
export function createBackgroundTimer(onEnd: () => void): BackgroundTimer {
  let worker = createWorker();
  let timer: ReturnType<typeof setTimeout> | undefined;
  let pendingDelay: number | null = null;

  function start(delay: number) {
    pendingDelay = delay;

    if (worker) {
      worker.postMessage(delay);
    } else {
      timer = setTimeout(end, delay);
    }
  }

  function end() {
    pendingDelay = null;
    onEnd();
  }

  worker?.addEventListener("message", end);
  // E.g. its file is gone after a deployment.
  worker?.addEventListener("error", () => {
    worker?.terminate();
    worker = null;

    if (pendingDelay !== null) {
      start(pendingDelay);
    }
  });

  return {
    start,
    stop: () => {
      worker?.terminate();
      clearTimeout(timer);
    },
  };
}

function createWorker(): Worker | null {
  try {
    return new Worker(new URL("./background-timer.worker.ts", import.meta.url), { type: "module" });
  } catch {
    return null;
  }
}
