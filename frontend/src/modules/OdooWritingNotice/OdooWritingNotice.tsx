import { PencilOffIcon } from "lucide-react";
import { Notice } from "@/components/Notice/Notice";
import styles from "./OdooWritingNotice.module.css";

// Above every page of an instance that may only read from Odoo, usually the development.
export function OdooWritingNotice() {
  return <Notice className={styles.notice} icon={PencilOffIcon} text="Writing to Odoo is switched off." />;
}
