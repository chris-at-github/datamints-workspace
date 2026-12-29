import { FolderIcon, StarIcon } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import { Field } from "@/components/Field";
import { NavigationButton, NavigationGroup } from "@/components/Navigation/Navigation";
import { Option, OptionList } from "@/components/OptionList/OptionList";
import {
  Picker,
  PickerContent,
  PickerGroupLabel,
  PickerHeading,
  PickerHint,
  PickerNavigation,
  PickerToolbar,
} from "@/components/Picker/Picker";
import { Segmented } from "@/components/Segmented/Segmented";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";

const ENTRIES = [
  { label: "Favorites", icon: StarIcon },
  { label: "Projects", icon: FolderIcon },
];

export function PickerDemo() {
  const [current, setCurrent] = useState("Favorites");

  return (
    <Dialog>
      <Dialog.Trigger render={<Button />}>Open picker</Dialog.Trigger>
      <Dialog.Popup>
        <Dialog.Header>
          <Dialog.Title>Choose a ticket</Dialog.Title>
          <Dialog.Close />
        </Dialog.Header>
        <Picker>
          <PickerNavigation>
            <NavigationGroup label="Personal" variant="picker">
              {ENTRIES.map(({ label, icon }) => (
                <NavigationButton
                  key={label}
                  icon={icon}
                  label={label}
                  isCurrent={current === label}
                  onClick={() => setCurrent(label)}
                />
              ))}
            </NavigationGroup>
          </PickerNavigation>
          <PickerContent>
            <PickerHeading>{current}</PickerHeading>
            <PickerToolbar>
              <Field.Control type="search" placeholder="Filter by number or title" aria-label="Filter by number or title" />
              <Segmented
                size="small"
                aria-label="Which tickets"
                options={[
                  { value: "mine", label: "Assigned to me" },
                  { value: "all", label: "All open" },
                ]}
                defaultValue="mine"
              />
            </PickerToolbar>
            <div>
              <PickerGroupLabel>Results</PickerGroupLabel>
              <OptionList>
                <Option
                  isCurrent
                  state="In Bearbeitung"
                  actions={<Button.Icon icon={StarIcon} isIconFilled variant="ghost" size="small" aria-label="Favorite HD 5218" />}
                >
                  <Ticket
                    type="helpdesk"
                    size="small"
                    isInline
                    title="Excel export fails"
                    number={<TicketNumber number="5218" />}
                    project="Support"
                  />
                </Option>
                <Option state="Zur Abnahme">
                  <Ticket
                    type="project"
                    size="small"
                    isInline
                    title="Relaunch of the start page"
                    number={<TicketNumber number="8797" />}
                    project="Website"
                  />
                </Option>
              </OptionList>
              <PickerHint>The first 2 of 14. Refine the search.</PickerHint>
            </div>
          </PickerContent>
        </Picker>
      </Dialog.Popup>
    </Dialog>
  );
}
