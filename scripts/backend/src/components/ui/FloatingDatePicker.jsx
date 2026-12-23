"use client";

import { Button } from "@/components/ui/button";
import { CalendarPicker } from "@/components/ui/calendar-picker";
import { useSettings } from "@/hooks/SettingsContext";
import { toWpDate, wpToLuxonFormat } from "@/lib/date-utils";
import { getMenuPadding } from "@/lib/menu-padding";
import { cn } from "@/lib/utils";
import { __ } from "@wordpress/i18n";
import { DateTime } from "luxon";
import { useLayoutEffect, useRef, useState, useId } from "react";
import { useClickAway } from "react-use";
import { toLocaleTag } from "@/lib/locale-tag";

export function FloatingDatePicker({
  value,
  onChange,
  wpTz = "UTC",
  className,
  disabled = false,
  defaultMonth,
  labelId,
  label,
}) {
  const buttonId = useId();
  const [open, setOpen] = useState(false);
  const { settings } = useSettings();
  const ref = useRef(null);
  const buttonRef = useRef(null);
  const panelRef = useRef(null);
  const [above, setAbove] = useState(false);
  const [shift, setShift] = useState(0);

  // Opens upward when the calendar does not fit below the button and moves
  // sideways at the screen edge, like the other menus. When it fits neither
  // above nor below, the page scrolls to show it.
  useLayoutEffect(() => {
    if (!open || !panelRef.current || !buttonRef.current) {
      setAbove(false);
      setShift(0);
      return;
    }
    const height = panelRef.current.offsetHeight + 8;
    const button = buttonRef.current.getBoundingClientRect();
    const pad = getMenuPadding();
    const panel = panelRef.current.getBoundingClientRect();
    const pastRight = panel.right - (window.innerWidth - pad.right);
    const pastLeft = pad.left - panel.left;
    if (pastRight > 0) {
      setShift(-pastRight);
    } else if (pastLeft > 0) {
      setShift(pastLeft);
    }
    const header = document
      .querySelector("header.sticky")
      ?.getBoundingClientRect();
    const top = Math.max(pad.top, header ? header.bottom + 8 : 0);
    if (button.bottom + height <= window.innerHeight - pad.bottom) return;
    if (button.top - height >= top) {
      setAbove(true);
    } else {
      panelRef.current.scrollIntoView({ block: "nearest" });
    }
  }, [open]);

  const closeAndReturn = () => {
    setOpen(false);
    buttonRef.current?.focus({ preventScroll: true });
  };

  useClickAway(ref, () => {
    if (open) setOpen(false);
  });

  // Normalize WP locale (e.g. de_DE → de-DE)
  const normalizeLocale = (loc) => {
    if (!loc) return "en";
    return toLocaleTag(loc);
  };

  const wpLocale =
    typeof eventkoi_params !== "undefined" && eventkoi_params.locale
      ? normalizeLocale(eventkoi_params.locale)
      : "en";
  const dateFormat = wpToLuxonFormat(
    settings?.date_format ||
      (typeof eventkoi_params !== "undefined" && eventkoi_params.date_format
        ? eventkoi_params.date_format
        : "F j, Y")
  );

  const pickerValue = value
    ? (() => {
        const wallDate = DateTime.fromJSDate(value, { zone: wpTz });
        if (!wallDate.isValid) {
          return null;
        }

        return new Date(wallDate.year, wallDate.month - 1, wallDate.day);
      })()
    : null;

  const fallbackMonth = defaultMonth
    ? (() => {
        const wallDate = DateTime.fromJSDate(defaultMonth, { zone: wpTz });
        if (!wallDate.isValid) return null;
        return new Date(wallDate.year, wallDate.month - 1, wallDate.day);
      })()
    : null;

  return (
    <div
      className="relative"
      ref={ref}
      onKeyDown={(event) => {
        if (event.key === "Escape" && open) {
          event.stopPropagation();
          closeAndReturn();
        }
      }}
      onBlur={(event) => {
        // Moving on with Tab closes it. A month change re-renders its own
        // arrows, which reports no new target and is not leaving.
        if (event.relatedTarget && !ref.current?.contains(event.relatedTarget)) {
          setOpen(false);
        }
      }}
    >
      <Button
        type="button"
        variant="outline"
        id={buttonId}
        ref={buttonRef}
        aria-haspopup="dialog"
        aria-expanded={open && !disabled}
        aria-labelledby={labelId ? `${labelId} ${buttonId}` : undefined}
        onClick={() => {
          if (!disabled) setOpen((prev) => !prev);
        }}
        disabled={disabled}
        className={cn(
          !value && "text-muted-foreground font-normal",
          "min-w-[116px] w-auto justify-start",
          className
        )}
      >
        {label && !labelId ? (
          <span className="sr-only">{`${label}: `}</span>
        ) : null}
        {value
          ? // Localized formatted value using Luxon locale
            toWpDate(
              DateTime.fromJSDate(value, { zone: wpTz }).setLocale(wpLocale),
              dateFormat
            )
          : __("Set date", "eventkoi-lite")}
      </Button>

      {open && !disabled && (
        <div
          ref={panelRef}
          role="dialog"
          aria-label={label || __("Choose a date", "eventkoi-lite")}
          className={cn(
            "absolute z-50 rounded-md border bg-background shadow-md scroll-mb-3",
            above ? "bottom-full mb-2" : "mt-2"
          )}
          style={shift ? { transform: `translateX(${shift}px)` } : undefined}
        >
          <CalendarPicker
            value={pickerValue}
            fallbackMonth={fallbackMonth}
            onChange={(date) => {
              closeAndReturn();

              if (!date) {
                // react-day-picker single mode fires onSelect(undefined)
                // when the user clicks the already-selected day.
                onChange(null);
                return;
              }

              // Build the wall date manually from Y/M/D parts
              const dtWall = DateTime.fromObject(
                {
                  year: date.getFullYear(),
                  month: date.getMonth() + 1,
                  day: date.getDate(),
                },
                { zone: wpTz }
              );

              onChange(dtWall); // Pass Luxon DateTime in WP timezone
            }}
          />
        </div>
      )}
    </div>
  );
}
