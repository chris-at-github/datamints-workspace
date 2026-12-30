import { ArrowLeftIcon } from "lucide-react";
import { Button } from "@/components/Button";
import { Dialog } from "@/components/Dialog";
import type { IconComponent } from "@/components/Icon/Icon";
import { Loading } from "@/components/Loading/Loading";

export type InputFooterProps = {
  label: string;
  icon: IconComponent;
  // There is nothing to write yet.
  disabled: boolean;
  isAsking: boolean;
  isBusy: boolean;
  isStopped: boolean;
  onBack: () => void;
  onSubmit: () => void;
};

// Writes, or decides about a contradiction.
export function InputFooter({ label, icon, disabled, isAsking, isBusy, isStopped, onBack, onSubmit }: InputFooterProps) {
  return (
    <Dialog.Footer>
      {isAsking && (
        <Dialog.FooterStart>
          <Loading>Improving the text …</Loading>
        </Dialog.FooterStart>
      )}
      {isStopped && (
        <Button icon={ArrowLeftIcon} disabled={isBusy} onClick={onBack}>
          Back
        </Button>
      )}
      <Button variant="primary" icon={icon} isLoading={isBusy} disabled={disabled} onClick={onSubmit}>
        {isStopped ? "Apply anyway" : label}
      </Button>
    </Dialog.Footer>
  );
}
