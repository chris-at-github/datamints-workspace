import { addTicket, removeTicket, setTicketArchived, setTicketReleased, type TicketKey } from "./tickets";
import { useListChange } from "./use-list-change";

// Changes the tickets in the own list.
export function useTicketActions() {
  const { isPending, run } = useListChange();

  const restore = (ticket: TicketKey) => run(() => setTicketArchived(ticket, false), { title: "Restored" });

  const add = (ticket: TicketKey, released: boolean) =>
    run(() => addTicket(ticket, released), { title: "Added to your list" });

  const setReleased = (ticket: TicketKey, released: boolean) =>
    run(() => setTicketReleased(ticket, released), { title: released ? "Released for Claude" : "Release ended" });

  const archive = (ticket: TicketKey) =>
    run(() => setTicketArchived(ticket, true), {
      title: "Archived",
      action: { children: "Undo", onClick: () => void restore(ticket) },
    });

  // Undo brings an archived ticket back to the archive, but never a release.
  const remove = (ticket: TicketKey, wasArchived = false) =>
    run(() => removeTicket(ticket), {
      title: "Removed from your list",
      action: {
        children: "Undo",
        onClick: () =>
          void run(
            async () => {
              await addTicket(ticket, false);

              if (wasArchived) {
                await setTicketArchived(ticket, true);
              }
            },
            { title: "Restored" },
          ),
      },
    });

  return { isPending, add, setReleased, archive, restore, remove };
}
