import { useState } from "react";
import { useRevalidator } from "react-router";
import { type ShowToastOptions, useToast } from "@/components/Toast/Toast";
import { isNotAuthenticated } from "./session";
import { ticketErrorMessage } from "./ticket-errors";

// Runs a change of the own list. The page loads its data again after every change, the answer is a toast.
export function useListChange() {
  const { revalidate } = useRevalidator();
  const { showToast } = useToast();
  const [isPending, setIsPending] = useState(false);

  async function run(change: () => Promise<unknown>, toast: ShowToastOptions) {
    setIsPending(true);

    try {
      await change();
      showToast(toast);
    } catch (error) {
      // Without a login loading the page again leads to the login.
      if (!isNotAuthenticated(error)) {
        showToast({ title: ticketErrorMessage(error), type: "error" });
      }
    }

    await revalidate();
    setIsPending(false);
  }

  return { isPending, run };
}
