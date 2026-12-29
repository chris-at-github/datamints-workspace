import type { IconComponent } from "@/components/Icon/Icon";
import { Button, type ButtonProps } from "./Button";
import { ButtonContent } from "./ButtonContent";

export type IconButtonProps = Omit<ButtonProps, "children" | "icon" | "iconOnly"> & {
  icon: IconComponent;
  // Filled shape for a pressed toggle, e.g. the star of a favorite.
  isIconFilled?: boolean;
};

// Icon-only buttons need an aria-label and should get a data-tooltip.
export function IconButton({ icon, isLoading, isIconFilled, disabled, ...props }: IconButtonProps) {
  return (
    <Button iconOnly disabled={disabled || isLoading} {...props}>
      <ButtonContent icon={icon} isLoading={isLoading} isIconFilled={isIconFilled} />
    </Button>
  );
}
