import { data } from "react-router";
import type { TicketKey } from "@/lib/tickets";

// The ticket a URL names; an invalid one is an unknown page.
export function parseTicket({ type, id }: { type: string; id: string }): TicketKey {
  if ((type !== "helpdesk" && type !== "project") || !/^[1-9]\d{0,8}$/.test(id)) {
    throw data(null, 404);
  }

  return { type, id: Number(id) };
}
