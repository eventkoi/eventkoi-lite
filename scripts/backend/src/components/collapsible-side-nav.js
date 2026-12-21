import { cn } from "@/lib/utils";
import { __ } from "@wordpress/i18n";
import { ChevronDown } from "lucide-react";
import { useEffect, useId, useState } from "react";
import { useLocation } from "react-router-dom";

/**
 * Side menus sit beside the page from the md breakpoint up. Below it they
 * would push the page far down, so narrow screens get one button that names
 * the current page and opens the full menu.
 */
export function CollapsibleSideNav({ currentLabel, label, className, children }) {
  const [open, setOpen] = useState(false);
  const location = useLocation();
  const menuId = useId();

  useEffect(() => {
    setOpen(false);
  }, [location.pathname]);

  return (
    <div className={className}>
      <button
        type="button"
        className="md:hidden mb-2 flex w-full items-center justify-between gap-2 rounded-lg border border-input bg-background px-3 py-2.5 text-start text-sm font-medium text-foreground"
        aria-expanded={open}
        aria-controls={menuId}
        aria-label={label ? `${label}: ${currentLabel}` : undefined}
        onClick={() => setOpen((value) => !value)}
      >
        <span className="min-w-0 truncate">{currentLabel}</span>
        <ChevronDown
          aria-hidden="true"
          className={cn("h-4 w-4 shrink-0 transition-transform", open && "rotate-180")}
        />
      </button>
      <div id={menuId} className={cn(open ? "block" : "hidden", "md:block")}>
        {children}
      </div>
    </div>
  );
}
