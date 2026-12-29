import { Tabs as TabsRoot, TabsList, TabsPanel, TabsTab, Toolbar } from "./Tabs";

export type { TabsListProps, TabsPanelProps, TabsProps, TabsTabProps, ToolbarProps } from "./Tabs";

export const Tabs = Object.assign(TabsRoot, { List: TabsList, Tab: TabsTab, Panel: TabsPanel, Toolbar });
