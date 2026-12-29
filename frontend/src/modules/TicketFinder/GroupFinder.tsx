import { FolderIcon, LifeBuoyIcon } from "lucide-react";
import { useRef, useState } from "react";
import { Dialog } from "@/components/Dialog";
import { NavigationButton, NavigationGroup } from "@/components/Navigation/Navigation";
import { Picker, PickerContent, PickerNavigation } from "@/components/Picker/Picker";
import type { TicketType } from "@/lib/tickets";
import type { GroupRow } from "./api";
import { findStartInput, handleOptionKeys } from "./finder-focus";
import { GroupChoice } from "./GroupPanel";

export type GroupFinderProps = {
  title: string;
  // Shown first.
  initialType?: TicketType;
  // A click on a team or project; the caller closes the dialog.
  onPick: (group: GroupRow) => void;
};

// The popup of a Dialog to choose a helpdesk team or a project.
export function GroupFinder(props: GroupFinderProps) {
  const popupRef = useRef<HTMLDivElement>(null);

  return (
    <Dialog.Popup ref={popupRef} initialFocus={() => findStartInput(popupRef.current) ?? true}>
      <GroupFinderContent {...props} />
    </Dialog.Popup>
  );
}

function GroupFinderContent({ title, initialType = "helpdesk", onPick }: GroupFinderProps) {
  const [type, setType] = useState(initialType);

  return (
    <>
      <Dialog.Header>
        <Dialog.Title>{title}</Dialog.Title>
        <Dialog.Close />
      </Dialog.Header>
      <Picker>
        <PickerNavigation>
          <NavigationGroup label="Create in" variant="picker">
            <NavigationButton
              icon={LifeBuoyIcon}
              label="Helpdesk"
              isCurrent={type === "helpdesk"}
              onClick={() => setType("helpdesk")}
            />
            <NavigationButton
              icon={FolderIcon}
              label="Projects"
              isCurrent={type === "project"}
              onClick={() => setType("project")}
            />
          </NavigationGroup>
        </PickerNavigation>
        <PickerContent onKeyDown={handleOptionKeys}>
          {/* Keyed, so the search starts empty after switching. */}
          <GroupChoice key={type} type={type} onChoose={onPick} />
        </PickerContent>
      </Picker>
    </>
  );
}
