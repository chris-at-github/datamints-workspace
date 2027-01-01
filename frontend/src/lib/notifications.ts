import { apiRequest } from "./api";
import type { ReleaseRequest } from "./release-requests";
import type { TicketReference } from "./ticket-drafts";

// What the assistant of the user has created.
export type NewDraft = { id: number; title: string };

// A message to the customer of a ticket, not sent when it was created.
export type NewMessage = { id: number; ticket: TicketReference };

export type Notifications = {
  requests: ReleaseRequest[];
  drafts: NewDraft[];
  messages: NewMessage[];
};

// Everything that is open or happened lately. What is new follows from the ids.
export const loadNotifications = () => apiRequest<Notifications>("/notifications");

// Missing in some browsers, e.g. on iOS outside an installed app.
export const canAskForNotifications = () => "Notification" in window && Notification.permission === "default";

export const askForNotifications = () => Notification.requestPermission();

export const notifyAboutRequest = ({ id, number, tickets }: ReleaseRequest, onOpen: () => void) =>
  notify(`Claude asks for ${number}`, tickets.map(({ title }) => title).join("\n"), `release-request-${id}`, onOpen);

export const notifyAboutDraft = ({ id, title }: NewDraft, onOpen: () => void) =>
  notify("New draft", title, `draft-${id}`, onOpen);

export const notifyAboutMessage = ({ id, ticket }: NewMessage, onOpen: () => void) =>
  notify("New message draft", ticket.title, `message-${id}`, onOpen);

// Shows a message outside the page. Several tabs use the same tag, so the browser shows it once.
function notify(title: string, body: string, tag: string, onOpen: () => void): void {
  if (!("Notification" in window) || Notification.permission !== "granted") {
    return;
  }

  try {
    const notification = new Notification(title, { body, tag });

    notification.onclick = () => {
      window.focus();
      notification.close();
      onOpen();
    };
  } catch {
    // Chrome on Android only allows notifications of a service worker. The list shows it anyway.
  }
}
