import { PinIcon } from "lucide-react";
import { useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { BackButton } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { Option, OptionList } from "@/components/OptionList/OptionList";
import { PickerGroupLabel, PickerHeading, PickerHint, PickerToolbar } from "@/components/Picker/Picker";
import { Segmented } from "@/components/Segmented/Segmented";
import { Ticket } from "@/components/Ticket/Ticket";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import type { TicketType } from "@/lib/tickets";
import { useLoad } from "@/lib/use-load";
import { type GroupRow, loadGroups, loadGroupTickets, searchGroups, setGroupPinned } from "./api";
import { OPTION_ATTRIBUTE, useStartFocus } from "./finder-focus";
import { type TicketOptionActions, TicketOptions } from "./TicketOptions";

const MIN_QUERY_LENGTH = 2;
const SEARCH_DELAY = 250;

const TEXTS: Record<TicketType, { heading: string; placeholder: string; empty: string; back: string }> = {
  helpdesk: { heading: "Choose a team", placeholder: "Search team", empty: "No team found.", back: "All teams" },
  project: {
    heading: "Choose a project",
    placeholder: "Search project or customer",
    empty: "No project found.",
    back: "All projects",
  },
};

export type GroupPanelProps = {
  type: TicketType;
  actions: TicketOptionActions;
};

// Two steps: choose a team or project, then one of its open tickets.
export function GroupPanel({ type, actions }: GroupPanelProps) {
  const [group, setGroup] = useState<GroupRow | null>(null);

  return group ? (
    <GroupTickets group={group} onBack={() => setGroup(null)} actions={actions} />
  ) : (
    <GroupChoice type={type} onChoose={setGroup} />
  );
}

export type GroupChoiceProps = {
  type: TicketType;
  onChoose: (group: GroupRow) => void;
};

// Without a query the pinned and recently used groups, from two characters a search in Odoo.
export function GroupChoice({ type, onChoose }: GroupChoiceProps) {
  const texts = TEXTS[type];
  const inputRef = useStartFocus();
  const [input, setInput] = useState("");
  const [pinError, setPinError] = useState<unknown>(null);
  const query = input.trim();
  const isSearching = query.length >= MIN_QUERY_LENGTH;
  const lists = useLoad("lists", () => loadGroups(type));
  const search = useLoad(isSearching ? query : null, () => searchGroups(type, query), SEARCH_DELAY);
  const shown = isSearching ? search : lists;

  async function togglePin(group: GroupRow) {
    setPinError(null);

    try {
      await setGroupPinned(group, !group.pinned);
      lists.reload();
      search.reload();
    } catch (error) {
      setPinError(error);
    }
  }

  const renderGroups = (groups: GroupRow[], emptyText: string) =>
    groups.length === 0 ? (
      <EmptyState>{emptyText}</EmptyState>
    ) : (
      <OptionList>
        {groups.map((group) => (
          <GroupOption key={group.id} group={group} onChoose={onChoose} onTogglePin={(row) => void togglePin(row)} />
        ))}
      </OptionList>
    );

  return (
    <>
      <PickerHeading>{texts.heading}</PickerHeading>
      <Field.Control
        ref={inputRef}
        type="search"
        value={input}
        onValueChange={setInput}
        placeholder={texts.placeholder}
        aria-label={texts.placeholder}
        data-autofocus
      />
      {pinError !== null && <Alert variant="error">{ticketErrorMessage(pinError)}</Alert>}
      {Boolean(shown.error) && <Alert variant="error">{ticketErrorMessage(shown.error)}</Alert>}
      {!shown.error && !shown.data && <Loading>{isSearching ? "Searching in Odoo …" : "Loading …"}</Loading>}
      {isSearching && search.data && (
        <div>
          <PickerGroupLabel>Results</PickerGroupLabel>
          {renderGroups(search.data.groups, texts.empty)}
          {search.data.total > search.data.groups.length && (
            <PickerHint>
              The first {search.data.groups.length} of {search.data.total}. Refine the search.
            </PickerHint>
          )}
        </div>
      )}
      {!isSearching && lists.data && (
        <div>
          {lists.data.pinned.length > 0 && (
            <>
              <PickerGroupLabel>Pinned</PickerGroupLabel>
              {renderGroups(lists.data.pinned, "")}
            </>
          )}
          <PickerGroupLabel>Recently used</PickerGroupLabel>
          {renderGroups(lists.data.recent, "Nothing used recently.")}
        </div>
      )}
    </>
  );
}

type GroupOptionProps = {
  group: GroupRow;
  onChoose: (group: GroupRow) => void;
  onTogglePin: (group: GroupRow) => void;
};

function GroupOption({ group, onChoose, onTogglePin }: GroupOptionProps) {
  return (
    <Option
      {...OPTION_ATTRIBUTE}
      onClick={() => onChoose(group)}
      actions={
        <Button.Icon
          icon={PinIcon}
          isIconFilled={group.pinned}
          variant="ghost"
          size="small"
          aria-pressed={group.pinned}
          aria-label={`Pin ${group.name}`}
          data-tooltip={group.pinned ? "Unpin" : "Pin"}
          data-tooltip-align="end"
          onClick={() => onTogglePin(group)}
        />
      }
    >
      <Ticket size="small" isInline title={group.name} titleLang="de" project={group.customer} />
    </Option>
  );
}

type Scope = "mine" | "all";

const SCOPES: { value: Scope; label: string }[] = [
  { value: "mine", label: "Assigned to me" },
  { value: "all", label: "All open" },
];

type GroupTicketsProps = {
  group: GroupRow;
  onBack: () => void;
  actions: TicketOptionActions;
};

// The filter works on the loaded tickets, the scope asks Odoo again.
function GroupTickets({ group, onBack, actions }: GroupTicketsProps) {
  const inputRef = useStartFocus();
  const [scope, setScope] = useState<Scope>("mine");
  const [filter, setFilter] = useState("");
  const { data, error, reload } = useLoad(scope, () => loadGroupTickets(group, scope === "mine"));

  return (
    <>
      <BackButton onClick={onBack}>{TEXTS[group.type].back}</BackButton>
      <PickerHeading lang="de">{group.name}</PickerHeading>
      <PickerToolbar>
        <Field.Control
          ref={inputRef}
          type="search"
          value={filter}
          onValueChange={setFilter}
          placeholder="Filter by number or title"
          aria-label="Filter by number or title"
          data-autofocus
        />
        <Segmented size="small" aria-label="Which tickets" options={SCOPES} value={scope} onValueChange={setScope} />
      </PickerToolbar>
      <TicketOptions
        tickets={{ data: data?.tickets, error, reload }}
        filter={filter}
        emptyText={scope === "mine" ? "Nothing assigned to you here." : "No open tickets."}
        actions={actions}
      />
    </>
  );
}
