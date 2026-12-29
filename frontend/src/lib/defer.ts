// For a promise a loader returns without waiting for it. It can fail before the page renders its
// <Await>; without this handler the browser would report an unhandled error. <Await> still gets it.
export function defer<T>(promise: Promise<T>): Promise<T> {
  promise.catch(() => undefined);

  return promise;
}
