import { HouseIcon, LayoutGridIcon, SproutIcon, TicketIcon } from "lucide-react";
import type { ReactNode } from "react";
import { Icon } from "@/components/Icon/Icon";
import { NavigationGroup, NavigationLink } from "@/components/Navigation/Navigation";
import { mergeClassName } from "@/lib/class-names";
import type { Profile } from "@/lib/session";
import { useReleaseRequests } from "@/lib/use-release-requests";
import { UserMenu } from "@/modules/UserMenu/UserMenu";
import styles from "./AppShell.module.css";

export type AppShellProps = {
  // The signed-in user; missing on public pages and if the profile could not be loaded.
  profile?: Profile;
  children: ReactNode;
};

// The frame of every page: brand and navigation in the sidebar, the page in <main>.
// Carries the global .page class (stacking context for popups in portals).
export function AppShell({ profile, children }: AppShellProps) {
  const { requests } = useReleaseRequests();

  return (
    <div className={mergeClassName("page", styles.app)}>
      <aside className={styles.app__sidebar} data-theme="muted">
        <div className={styles.brand}>
          <span className={styles.brand__logo} data-theme="dark" aria-hidden="true">
            <Icon icon={SproutIcon} />
          </span>
          <span className={styles.brand__name}>
            Workspace<span className={styles.brand__claim}>datamints</span>
          </span>
        </div>
        <nav className={styles.app__navigation} aria-label="Main">
          <NavigationGroup label="General">
            <NavigationLink to="/" icon={HouseIcon} label="Start" />
            <NavigationLink
              to="/tickets"
              icon={TicketIcon}
              label="Tickets"
              count={requests.length}
              isCountPrimary
              countLabel={`${requests.length} ${requests.length === 1 ? "request" : "requests"} of Claude`}
            />
          </NavigationGroup>
          {import.meta.env.DEV && (
            <NavigationGroup label="Development">
              <NavigationLink to="/components" icon={LayoutGridIcon} label="Components" />
            </NavigationGroup>
          )}
        </nav>
        {profile && (
          <div className={styles.app__user}>
            <UserMenu name={profile.name} />
          </div>
        )}
      </aside>
      <main className={styles.app__main} data-theme="default">
        {children}
      </main>
    </div>
  );
}
