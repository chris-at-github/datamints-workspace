import { ArchiveIcon, PlusIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { useNavigate, useRevalidator } from "react-router";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { PageHeader } from "@/components/PageHeader/PageHeader";
import { defer } from "@/lib/defer";
import { getTicketPath, loadTicketList } from "@/lib/tickets";
import { useNotifications } from "@/lib/use-notifications";
import { NotificationNotice } from "@/modules/NotificationNotice/NotificationNotice";
import { ReleaseRequests } from "@/modules/ReleaseRequests/ReleaseRequests";
import { NewDraftDialog } from "@/modules/TicketDraft/NewDraftDialog";
import { TicketFinder } from "@/modules/TicketFinder/TicketFinder";
import { TicketList } from "@/modules/TicketList/TicketList";
import type { Route } from "./+types/tickets";

export function clientLoader() {
  return { list: defer(loadTicketList(false)) };
}

export default function Tickets({ loaderData: { list } }: Route.ComponentProps) {
  const navigate = useNavigate();
  const { revalidate } = useRevalidator();
  const [isFinderOpen, setIsFinderOpen] = useState(false);
  const { newDraftCount, newMessages } = useNotifications();
  const newCount = newDraftCount + newMessages.length;
  const listedCountRef = useRef(newCount);

  // Only drafts of tickets and messages that arrive while the list is open, it was just loaded otherwise.
  useEffect(() => {
    if (newCount !== listedCountRef.current) {
      listedCountRef.current = newCount;
      void revalidate();
    }
  }, [newCount, revalidate]);

  return (
    <>
      <title>Tickets | Workspace</title>
      <PageHeader
        title="Tickets"
        actions={
          <>
            <Dialog open={isFinderOpen} onOpenChange={setIsFinderOpen}>
              <Dialog.Trigger render={<Button variant="primary" icon={PlusIcon} />}>Add ticket …</Dialog.Trigger>
              <TicketFinder
                title="Add ticket"
                onPick={(ticket) => void navigate(getTicketPath(ticket))}
                onAdded={() => void revalidate()}
              />
            </Dialog>
            <NewDraftDialog />
            <Button.Link to="/tickets/archive" icon={ArchiveIcon}>
              Archive
            </Button.Link>
          </>
        }
      />
      <NotificationNotice />
      <ReleaseRequests />
      <TicketList list={list} label="Your tickets" emptyText="No tickets in your list." />
    </>
  );
}
