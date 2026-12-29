import { CheckIcon, PlusIcon, StarIcon } from "lucide-react";
import { type ReactNode, useState } from "react";
import { Alert } from "@/components/Alert/Alert";
import { Button } from "@/components/Button";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Field } from "@/components/Field";
import { Loading } from "@/components/Loading/Loading";
import { Option, OptionList } from "@/components/OptionList/OptionList";
import { PickerHeading } from "@/components/Picker/Picker";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { ticketTypeAbbreviation } from "@/components/TicketBadge/TicketBadge";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { getTicketKey, type TicketRow } from "@/lib/tickets";
import type { LoadState } from "@/lib/use-load";
import { OPTION_ATTRIBUTE, useStartFocus } from "./finder-focus";

// What the options of every list can do; the finder keeps the state.
export type TicketOptionActions = {
  onPick: (ticket: TicketRow) => void;
  onToggleFavorite: (ticket: TicketRow) => void;
  // Without it the finder only picks a ticket.
  onAdd?: (ticket: TicketRow) => void;
  // The row with the changes made since it was loaded.
  getCurrent: (ticket: TicketRow) => TicketRow;
  isPending: (ticket: TicketRow) => boolean;
};

type TicketOptionProps = {
  ticket: TicketRow;
  actions: TicketOptionActions;
};

function TicketOption({ ticket, actions: { onPick, onToggleFavorite, onAdd, getCurrent, isPending } }: TicketOptionProps) {
  const { favorite, added } = getCurrent(ticket);
  const isDisabled = isPending(ticket);
  const name = `${ticketTypeAbbreviation(ticket.type)} ${ticket.number}`;

  return (
    <Option
      {...OPTION_ATTRIBUTE}
      onClick={() => onPick(ticket)}
      state={ticket.stage}
      actions={
        <>
          <Button.Icon
            icon={StarIcon}
            isIconFilled={favorite}
            variant="ghost"
            size="small"
            aria-pressed={favorite}
            aria-label={`Favorite ${name}`}
            data-tooltip={favorite ? "Remove from favorites" : "Add to favorites"}
            data-tooltip-align="end"
            disabled={isDisabled}
            focusableWhenDisabled
            onClick={() => onToggleFavorite(ticket)}
          />
          {onAdd && (
            <Button.Icon
              icon={added ? CheckIcon : PlusIcon}
              variant="ghost"
              size="small"
              aria-label={added ? `${name} is in your list` : `Add ${name}`}
              data-tooltip={added ? "In your list" : "Add to your list"}
              data-tooltip-align="end"
              disabled={isDisabled || added}
              focusableWhenDisabled
              onClick={() => onAdd(ticket)}
            />
          )}
        </>
      }
    >
      <Ticket
        type={ticket.type}
        size="small"
        isInline
        title={ticket.title}
        titleLang="de"
        number={<TicketNumber number={ticket.number} />}
        project={ticket.group}
      />
    </Option>
  );
}

export type TicketOptionsProps = {
  tickets: LoadState<TicketRow[]>;
  // Only shows tickets whose number or title contains it.
  filter?: string;
  emptyText: ReactNode;
  actions: TicketOptionActions;
};

// The found tickets, or loading, error or empty state instead.
export function TicketOptions({ tickets, filter = "", emptyText, actions }: TicketOptionsProps) {
  const query = filter.trim().toLowerCase();

  if (tickets.error) {
    return <Alert variant="error">{ticketErrorMessage(tickets.error)}</Alert>;
  }

  if (!tickets.data) {
    return <Loading>Loading …</Loading>;
  }

  const matches = tickets.data.filter(({ number, title }) => number.includes(query) || title.toLowerCase().includes(query));

  if (matches.length === 0) {
    return <EmptyState>{query && tickets.data.length > 0 ? "No ticket matches." : emptyText}</EmptyState>;
  }

  return (
    <OptionList>
      {matches.map((ticket) => (
        <TicketOption key={getTicketKey(ticket)} ticket={ticket} actions={actions} />
      ))}
    </OptionList>
  );
}

export type TicketListPanelProps = Omit<TicketOptionsProps, "filter"> & {
  heading: string;
};

// A personal list with a filter.
export function TicketListPanel({ heading, ...props }: TicketListPanelProps) {
  const inputRef = useStartFocus();
  const [filter, setFilter] = useState("");

  return (
    <>
      <PickerHeading>{heading}</PickerHeading>
      <Field.Control
        ref={inputRef}
        type="search"
        value={filter}
        onValueChange={setFilter}
        placeholder="Filter by number or title"
        aria-label="Filter by number or title"
        data-autofocus
      />
      <TicketOptions filter={filter} {...props} />
    </>
  );
}
