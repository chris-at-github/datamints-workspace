import { deleteDraft, setDraftArchived } from "./ticket-drafts";
import { useListChange } from "./use-list-change";

// Changes the drafts in the own list.
export function useDraftActions() {
  const { isPending, run } = useListChange();

  const restore = (id: number) => run(() => setDraftArchived(id, false), { title: "Restored" });

  const archive = (id: number) =>
    run(() => setDraftArchived(id, true), {
      title: "Archived",
      action: { children: "Undo", onClick: () => void restore(id) },
    });

  // For good, so the caller asks first.
  const remove = (id: number) => run(() => deleteDraft(id), { title: "Draft deleted" });

  return { isPending, archive, restore, remove };
}
