import { ArchiveIcon, ArchiveRestoreIcon, Trash2Icon } from "lucide-react";
import { Button } from "@/components/Button";
import { ListRow } from "@/components/ListRow/ListRow";
import { Tag } from "@/components/Tag/Tag";
import { Ticket } from "@/components/Ticket/Ticket";
import { Time } from "@/components/Time/Time";
import { type DraftState, getDraftPath, type ListedDraft, UNTITLED } from "@/lib/ticket-drafts";
import { useDraftActions } from "@/lib/use-draft-actions";
import { DeleteDraft } from "@/modules/TicketDraft/DeleteDraft";

const STATES: Record<Exclude<DraftState, "open">, string> = {
  creating: "Being created",
  unclear: "Creation unclear",
  created: "Not opened yet",
};

export function DraftListRow({ draft, isArchive }: { draft: ListedDraft; isArchive: boolean }) {
  const { isPending, archive, restore, remove } = useDraftActions();
  const title = draft.title.trim();

  return (
    <ListRow
      main={
        <Ticket
          type={draft.type ?? undefined}
          size="default"
          isMuted={isArchive}
          title={title || UNTITLED}
          titleLang={title ? "de" : undefined}
          to={getDraftPath(draft.id)}
          project={draft.group}
          activity={<Time isoString={draft.lastActivityAt} format="relative" />}
          meta={[
            <Tag key="draft">Draft</Tag>,
            draft.state !== "open" && <Tag key="state">{STATES[draft.state]}</Tag>,
            draft.byAssistant && <Tag key="claude">Claude</Tag>,
            draft.parent && <Tag key="parent">Subtask of {draft.parent.number}</Tag>,
          ].filter(Boolean)}
        />
      }
      actions={
        // Only an open draft can be changed.
        draft.state === "open" && (
          <>
            <Button
              size="small"
              icon={isArchive ? ArchiveRestoreIcon : ArchiveIcon}
              aria-label={`${isArchive ? "Restore" : "Archive"} draft ${title || UNTITLED}`}
              disabled={isPending}
              onClick={() => void (isArchive ? restore : archive)(draft.id)}
            >
              {isArchive ? "Restore" : "Archive"}
            </Button>
            <DeleteDraft
              trigger={
                <Button.Icon
                  size="small"
                  variant="ghost"
                  icon={Trash2Icon}
                  aria-label={`Delete draft ${title || UNTITLED}`}
                  data-tooltip="Delete draft"
                  data-tooltip-align="end"
                  disabled={isPending}
                />
              }
              onDelete={() => void remove(draft.id)}
            />
          </>
        )
      }
    />
  );
}
