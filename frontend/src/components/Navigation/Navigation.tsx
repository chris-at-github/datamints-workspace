import { type ComponentProps, type ReactNode, useId } from "react";
import { NavLink, type NavLinkProps } from "react-router";
import { Icon, type IconComponent } from "@/components/Icon/Icon";
import { Indicator } from "@/components/Indicator/Indicator";
import { mergeClassName } from "@/lib/class-names";
import styles from "./Navigation.module.css";

export type NavigationGroupProps = {
  // Label above the entries; hidden in the icon bar.
  label: string;
  // "picker": entries are buttons that switch a list, shown as a bar with labels on mobile.
  variant?: "default" | "picker";
  children: ReactNode;
};

// A group of entries, labelled for screen readers by its visible label.
export function NavigationGroup({ label, variant = "default", children }: NavigationGroupProps) {
  const labelId = useId();

  return (
    <div className={variant === "picker" ? styles["navigation__section--picker"] : undefined}>
      <div className={styles.navigation__group} id={labelId}>
        {label}
      </div>
      <div className={styles.navigation} role="group" aria-labelledby={labelId}>
        {children}
      </div>
    </div>
  );
}

type ItemContentProps = {
  icon: IconComponent;
  label: string;
  // Counter after the label, a badge on the icon in the icon bar; hidden at 0.
  count?: number;
  // The counted items wait for the user.
  isCountPrimary?: boolean;
  // Accessible name of the counter, e.g. "4 items need you".
  countLabel?: string;
};

function ItemContent({ icon, label, count, isCountPrimary, countLabel }: ItemContentProps) {
  return (
    <>
      <Icon icon={icon} />
      <span className={styles.navigation__label}>{label}</span>
      {count !== undefined && (
        <Indicator
          className={styles.navigation__count}
          isPrimary={isCountPrimary}
          aria-label={countLabel}
          hidden={count === 0}
        >
          {count}
        </Indicator>
      )}
    </>
  );
}

export type NavigationLinkProps = Omit<NavLinkProps, "children" | "className"> &
  ItemContentProps & {
    className?: string;
  };

// Entry of the main navigation; the name shows as tooltip in the icon bar.
// NavLink marks the entry of the current page and its sub pages, also with aria-current.
export function NavigationLink({
  icon,
  label,
  count,
  isCountPrimary,
  countLabel,
  className,
  ...props
}: NavigationLinkProps) {
  return (
    <NavLink
      className={({ isActive }) =>
        mergeClassName(styles.navigation__item, isActive ? styles["navigation__item--active"] : undefined, className)
      }
      data-tooltip={label}
      data-tooltip-position="right"
      {...props}
    >
      <ItemContent icon={icon} label={label} count={count} isCountPrimary={isCountPrimary} countLabel={countLabel} />
    </NavLink>
  );
}

export type NavigationButtonProps = Omit<ComponentProps<"button">, "children"> &
  ItemContentProps & {
    // The entry whose list is shown, in a group with variant="picker".
    isCurrent?: boolean;
  };

// Looks like a NavigationLink but opens something, e.g. as trigger of a menu, or switches a list.
export function NavigationButton({
  icon,
  label,
  count,
  isCountPrimary,
  countLabel,
  isCurrent,
  className,
  ...props
}: NavigationButtonProps) {
  return (
    <button
      type="button"
      className={mergeClassName(mergeClassName(styles.navigation__item, styles["navigation__item--button"]), className)}
      aria-current={isCurrent ? "true" : undefined}
      data-tooltip={label}
      data-tooltip-position="right"
      {...props}
    >
      <ItemContent icon={icon} label={label} count={count} isCountPrimary={isCountPrimary} countLabel={countLabel} />
    </button>
  );
}
