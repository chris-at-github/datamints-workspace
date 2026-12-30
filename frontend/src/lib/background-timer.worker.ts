// Runs in a worker, see background-timer.ts: answers after the time the page sends.
self.addEventListener("message", ({ data }: MessageEvent<number>) => {
  setTimeout(() => self.postMessage(null), data);
});
