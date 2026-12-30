import { FolderIcon, KeyboardIcon, LifeBuoyIcon, StarIcon, UserCheckIcon } from "lucide-react";
import { type KeyboardEvent, useRef, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Dialog } from "@/components/Dialog";
import type { IconComponent } from "@/components/Icon/Icon";
import { NavigationButton, NavigationGroup } from "@/components/Navigation/Navigation";
import { Picker, PickerContent, PickerNavigation } from "@/components/Picker/Picker";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { addTicket, getTicketKey, setTicketFavorite, type TicketRow } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import { loadFavorites, loadRecentlyWorked } from "./api";
import { findStartInput, handleOptionKeys } from "./finder-focus";
import { GroupPanel } from "./GroupPanel";
import { NumberPanel } from "./NumberPanel";
import { TicketListPanel, type TicketOptionActions } from "./TicketOptions";

type View = "favorites" | "recently-worked" | "helpdesk" | "projects" | "number";

const NAVIGATION: { label: string; entries: { view: View; label: string; icon: IconComponent }[] }[] = [
  {
    label: "Personal",
    entries: [
      { view: "favorites", label: "Favorites", icon: StarIcon },
      { view: "recently-worked", label: "Recently worked", icon: UserCheckIcon },
    ],
  },
  {
    label: "Search",
    entries: [
      { view: "helpdesk", label: "Helpdesk", icon: LifeBuoyIcon },
      { view: "projects", label: "Projects", icon: FolderIcon },
    ],
  },
  { label: "Direct", entries: [{ view: "number", label: "Enter number", icon: KeyboardIcon }] },
];

// The last used entry is only a setting of the interface, so it stays in the browser.
const VIEW_STORAGE_KEY = "ticket-finder:view";

function readStoredView(): View {
  const stored = window.localStorage.getItem(VIEW_STORAGE_KEY);
  const entry = NAVIGATION.flatMap(({ entries }) => entries).find(({ view }) => view === stored);

  return entry?.view ?? "favorites";
}

export type TicketFinderProps = {
  title: string;
  // A click on a ticket; the caller closes the dialog.
  onPick: (ticket: TicketRow) => void;
  // Shows a button on every ticket that adds it to the own list; called after it was added.
  onAdded?: (ticket: TicketRow) => void;
};

// The popup of a Dialog. Its content is mounted with every opening, so it always starts fresh.
export function TicketFinder(props: TicketFinderProps) {
  const popupRef = useRef<HTMLDivElement>(null);

  return (
    <Dialog.Popup ref={popupRef} initialFocus={() => findStartInput(popupRef.current) ?? true}>
      <FinderContent {...props} />
    </Dialog.Popup>
  );
}

function FinderContent({ title, onPick, onAdded }: TicketFinderProps) {
  const [view, setView] = useState<View>(readStoredView);
  // Rows changed since they were loaded, by ticket.
  const [changes, setChanges] = useState<ReadonlyMap<string, TicketRow>>(new Map());
  const [pending, setPending] = useState<ReadonlySet<string>>(new Set());
  const [error, setError] = useState<unknown>(null);
  // Not stored, a release is a decision for these tickets.
  const [isReleasing, setIsReleasing] = useState(true);
  // "#" only switches to the number as the first key after opening.
  const hasTypedRef = useRef(false);

  function changeView(next: View) {
    setView(next);
    setError(null);
    window.localStorage.setItem(VIEW_STORAGE_KEY, next);
  }

  function handleKeyDownCapture(event: KeyboardEvent) {
    if (event.key.length !== 1 || hasTypedRef.current) {
      return;
    }

    hasTypedRef.current = true;

    if (event.key === "#") {
      event.preventDefault();
      setView("number");
    }
  }

  const getCurrent = (ticket: TicketRow) => changes.get(getTicketKey(ticket)) ?? ticket;

  async function change(ticket: TicketRow, values: Partial<TicketRow>, save: () => Promise<void>): Promise<boolean> {
    const key = getTicketKey(ticket);

    setPending((current) => new Set(current).add(key));
    setError(null);

    try {
      await save();
      setChanges((current) => new Map(current).set(key, { ...(current.get(key) ?? ticket), ...values }));

      return true;
    } catch (reason) {
      setError(reason);

      return false;
    } finally {
      setPending((current) => new Set([...current].filter((item) => item !== key)));
    }
  }

  async function toggleFavorite(ticket: TicketRow) {
    const favorite = !getCurrent(ticket).favorite;

    await change(ticket, { favorite }, () => setTicketFavorite(ticket, favorite));
  }

  async function add(ticket: TicketRow) {
    if (await change(ticket, { added: true }, () => addTicket(ticket, isReleasing))) {
      onAdded?.(ticket);
    }
  }

  const actions: TicketOptionActions = {
    onPick,
    onToggleFavorite: (ticket) => void toggleFavorite(ticket),
    onAdd: onAdded && ((ticket) => void add(ticket)),
    getCurrent,
    isPending: (ticket) => pending.has(getTicketKey(ticket)),
  };

  return (
    <>
      <Dialog.Header>
        <Dialog.Title>{title}</Dialog.Title>
        <Dialog.Close />
      </Dialog.Header>
      <Picker onKeyDownCapture={handleKeyDownCapture}>
        <PickerNavigation>
          {NAVIGATION.map(({ label, entries }) => (
            <NavigationGroup key={label} label={label} variant="picker">
              {entries.map((entry) => (
                <NavigationButton
                  key={entry.view}
                  icon={entry.icon}
                  label={entry.label}
                  isCurrent={view === entry.view}
                  onClick={() => changeView(entry.view)}
                />
              ))}
            </NavigationGroup>
          ))}
        </PickerNavigation>
        <PickerContent onKeyDown={handleOptionKeys}>
          {error !== null && <Alert variant="error">{ticketErrorMessage(error)}</Alert>}
          {view === "favorites" && <Favorites actions={actions} />}
          {view === "recently-worked" && <RecentlyWorked actions={actions} />}
          {/* Keyed, so switching between the two starts with the choice of a group again. */}
          {view === "helpdesk" && <GroupPanel key="helpdesk" type="helpdesk" actions={actions} />}
          {view === "projects" && <GroupPanel key="project" type="project" actions={actions} />}
          {view === "number" && <NumberPanel actions={actions} />}
        </PickerContent>
      </Picker>
      {onAdded && (
        <Dialog.Footer>
          <Dialog.FooterStart>
            <CheckboxField checked={isReleasing} onCheckedChange={setIsReleasing}>
              Release for Claude
            </CheckboxField>
          </Dialog.FooterStart>
        </Dialog.Footer>
      )}
    </>
  );
}

function Favorites({ actions }: { actions: TicketOptionActions }) {
  const tickets = useLoad("favorites", loadFavorites);

  return <TicketListPanel heading="Favorites" tickets={tickets} emptyText="No favorites yet." actions={actions} />;
}

function RecentlyWorked({ actions }: { actions: TicketOptionActions }) {
  const tickets = useLoad("recently-worked", loadRecentlyWorked);

  return (
    <TicketListPanel
      heading="Recently worked"
      tickets={tickets}
      emptyText="No open tickets are assigned to you."
      actions={actions}
    />
  );
}
