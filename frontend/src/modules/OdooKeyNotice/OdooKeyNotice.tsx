import { KeyRoundIcon } from "lucide-react";
import { useLocation } from "react-router";
import { Button } from "@/components/Button";
import { Notice } from "@/components/Notice/Notice";
import type { Profile } from "@/lib/session";
import styles from "./OdooKeyNotice.module.css";

const TEXTS = {
  missing: "Your Odoo API key is missing.",
  rejected: "Odoo no longer accepts your API key.",
};

// Above every page until a valid key is stored; the settings show the state themselves.
export function OdooKeyNotice({ status }: { status: Profile["odooKeyStatus"] }) {
  const { pathname } = useLocation();

  if (status === "valid" || pathname === "/settings") {
    return null;
  }

  return (
    <Notice className={styles.notice} icon={KeyRoundIcon} text={TEXTS[status]}>
      <Button.Link to="/settings" size="small">
        Open settings
      </Button.Link>
    </Notice>
  );
}
