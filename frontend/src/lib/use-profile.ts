import { useOutletContext } from "react-router";
import type { Profile } from "./session";

// The signed-in user, for all pages below src/routes/protected/.
export function useProfile(): Profile {
  return useOutletContext<Profile>();
}
