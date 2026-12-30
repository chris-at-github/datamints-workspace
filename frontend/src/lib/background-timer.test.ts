import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { createBackgroundTimer } from "./background-timer";

beforeEach(() => {
  vi.useFakeTimers();
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

class FakeWorker extends EventTarget {
  static last: FakeWorker;
  postMessage = vi.fn();
  terminate = vi.fn();

  constructor() {
    super();
    FakeWorker.last = this;
  }
}

it("lets the worker measure the time", () => {
  vi.stubGlobal("Worker", FakeWorker);
  const onEnd = vi.fn();
  const timer = createBackgroundTimer(onEnd);
  timer.start(5000);

  expect(FakeWorker.last.postMessage).toHaveBeenCalledWith(5000);
  // The timer of the page is the one that gets slowed down.
  vi.advanceTimersByTime(10000);
  expect(onEnd).not.toHaveBeenCalled();

  FakeWorker.last.dispatchEvent(new MessageEvent("message"));
  expect(onEnd).toHaveBeenCalledTimes(1);

  timer.stop();
  expect(FakeWorker.last.terminate).toHaveBeenCalled();
});

it("goes on with a normal timer if the worker fails", () => {
  vi.stubGlobal("Worker", FakeWorker);
  const onEnd = vi.fn();
  const timer = createBackgroundTimer(onEnd);
  timer.start(5000);
  FakeWorker.last.dispatchEvent(new Event("error"));

  vi.advanceTimersByTime(5000);
  expect(onEnd).toHaveBeenCalledTimes(1);

  timer.start(5000);
  vi.advanceTimersByTime(5000);
  expect(onEnd).toHaveBeenCalledTimes(2);
});

it("works without workers and can be stopped", () => {
  vi.stubGlobal("Worker", undefined);
  const onEnd = vi.fn();
  const timer = createBackgroundTimer(onEnd);

  timer.start(5000);
  vi.advanceTimersByTime(5000);
  expect(onEnd).toHaveBeenCalledTimes(1);

  timer.start(5000);
  timer.stop();
  vi.advanceTimersByTime(5000);
  expect(onEnd).toHaveBeenCalledTimes(1);
});
