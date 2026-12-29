import { HouseIcon, LayoutGridIcon, SproutIcon } from "lucide-react";
import type { ReactNode } from "react";
import { Icon } from "@/components/Icon/Icon";
import { NavigationGroup, NavigationLink } from "@/components/Navigation/Navigation";
import { mergeClassName } from "@/lib/class-names";
import styles from "./AppShell.module.css";

// The frame of every page: brand and navigation in the sidebar, the page in <main>.
// Carries the global .page class (stacking context for popups in portals).
export function AppShell({ children }: { children: ReactNode }) {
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
          </NavigationGroup>
          {import.meta.env.DEV && (
            <NavigationGroup label="Development">
              <NavigationLink to="/components" icon={LayoutGridIcon} label="Components" />
            </NavigationGroup>
          )}
        </nav>
      </aside>
      <main className={styles.app__main} data-theme="default">
        {children}
      </main>
    </div>
  );
}
