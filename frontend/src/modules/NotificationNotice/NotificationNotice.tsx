import { BellIcon } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/Button";
import { Notice } from "@/components/Notice/Notice";
import { loadClaudeToken } from "@/lib/claude";
import { askForNotifications, canAskForNotifications } from "@/lib/notifications";
import { useLoad } from "@/lib/use-load";
import styles from "./NotificationNotice.module.css";

// Only for users of Claude who have not decided yet. Browsers want a click before they ask.
export function NotificationNotice() {
  const [canAsk, setCanAsk] = useState(canAskForNotifications);
  const { data: token } = useLoad(canAsk ? "claude-token" : null, loadClaudeToken);

  return (
    canAsk &&
    token?.exists && (
      <Notice className={styles.notice} icon={BellIcon} text="See at once when Claude asks for a ticket.">
        <Button size="small" onClick={() => void askForNotifications().then(() => setCanAsk(canAskForNotifications()))}>
          Enable notifications
        </Button>
      </Notice>
    )
  );
}
