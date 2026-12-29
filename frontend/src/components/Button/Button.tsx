import { Button as BaseButton } from "@base-ui/react/button";
import type { IconComponent } from "@/components/Icon/Icon";
import { mergeStateClassName } from "@/lib/class-names";
import { buttonClassName, type ButtonStyleProps } from "./button-class-name";
import { ButtonContent } from "./ButtonContent";

export type ButtonProps = BaseButton.Props & ButtonStyleProps & {
  // Icon before the text.
  icon?: IconComponent;
  // Replaces the icon by a spinning loader and disables the button.
  isLoading?: boolean;
  // Square button with only an icon; needs an aria-label.
  iconOnly?: boolean;
};

export function Button({ variant, size, icon, isLoading, iconOnly, disabled, className, children, ...props }: ButtonProps) {
  return (
    <BaseButton
      className={mergeStateClassName(buttonClassName({ variant, size }, iconOnly), className)}
      disabled={disabled || isLoading}
      {...props}
    >
      <ButtonContent icon={icon} isLoading={isLoading}>
        {children}
      </ButtonContent>
    </BaseButton>
  );
}
