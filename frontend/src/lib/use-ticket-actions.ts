import { useState } from "react";
import { useRevalidator } from "react-router";
import { type ShowToastOptions, useToast } from "@/components/Toast/Toast";
import { isNotAuthenticated } from "./session";
import { ticketErrorMessage } from "./ticket-errors";
import { addTicket, removeTicket, setTicketArchived, type TicketKey } from "./tickets";

// Changes the own list. The page loads its data again after every change, the answer is a toast.
export function useTicketActions() {
  const { revalidate } = useRevalidator();
  const { showToast } = useToast();
  const [isPending, setIsPending] = useState(false);

  async function run(change: () => Promise<void>, toast: ShowToastOptions) {
    setIsPending(true);

    try {
      await change();
      showToast(toast);
    } catch (error) {
      // Without a login loading the page again leads to the login.
      if (!isNotAuthenticated(error)) {
        showToast({ title: ticketErrorMessage(error), type: "error" });
      }
    }

    await revalidate();
    setIsPending(false);
  }

  const restore = (ticket: TicketKey) => run(() => setTicketArchived(ticket, false), { title: "Restored" });

  const add = (ticket: TicketKey) => run(() => addTicket(ticket), { title: "Added to your list" });

  const archive = (ticket: TicketKey) =>
    run(() => setTicketArchived(ticket, true), {
      title: "Archived",
      action: { children: "Undo", onClick: () => void restore(ticket) },
    });

  // Undo brings an archived ticket back to the archive.
  const remove = (ticket: TicketKey, wasArchived = false) =>
    run(() => removeTicket(ticket), {
      title: "Removed from your list",
      action: {
        children: "Undo",
        onClick: () =>
          void run(
            async () => {
              await addTicket(ticket);

              if (wasArchived) {
                await setTicketArchived(ticket, true);
              }
            },
            { title: "Restored" },
          ),
      },
    });

  return { isPending, add, archive, restore, remove };
}
