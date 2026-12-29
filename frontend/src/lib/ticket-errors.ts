import { errorMessage } from "./error-message";

const MESSAGES: Record<string, string> = {
  odoo_key_missing: "Your Odoo API key is missing.",
  odoo_key_rejected: "Odoo no longer accepts your API key.",
  odoo_unreachable: "Odoo does not respond. Try again in a moment.",
  ticket_not_found: "Odoo has no such ticket, or you may not read it.",
  group_not_found: "Odoo has no such team or project, or you may not read it.",
  ticket_not_in_list: "The ticket is not in your list anymore.",
};

const FALLBACK = "Odoo answered with an error.";

// The text for a stable error code, e.g. of a list that could not be refreshed.
export const ticketCodeMessage = (code: string) => MESSAGES[code] ?? FALLBACK;

// The text for a failed request; throws what the page cannot explain, e.g. a missing login.
export const ticketErrorMessage = (error: unknown) => errorMessage(error, MESSAGES, FALLBACK);
