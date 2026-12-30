import type { ReleaseRequest } from "./release-requests";

// Missing in some browsers, e.g. on iOS outside an installed app.
export const canAskForNotifications = () => "Notification" in window && Notification.permission === "default";

export const askForNotifications = () => Notification.requestPermission();

// Shows a request of Claude outside the page.
export function notifyAboutRequest({ id, number, tickets }: ReleaseRequest, onOpen: () => void): void {
  if (!("Notification" in window) || Notification.permission !== "granted") {
    return;
  }

  try {
    const notification = new Notification(`Claude asks for ${number}`, {
      body: tickets.map(({ title }) => title).join("\n"),
      // Several tabs lead to one notification.
      tag: `release-request-${id}`,
    });

    notification.onclick = () => {
      window.focus();
      notification.close();
      onOpen();
    };
  } catch {
    // Chrome on Android only allows notifications of a service worker. The list shows the request anyway.
  }
}
