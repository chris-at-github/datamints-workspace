import { addTicket, removeTicket, setTicketArchived, type TicketKey } from "./tickets";
import { useListChange } from "./use-list-change";

// Changes the tickets in the own list.
export function useTicketActions() {
  const { isPending, run } = useListChange();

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
