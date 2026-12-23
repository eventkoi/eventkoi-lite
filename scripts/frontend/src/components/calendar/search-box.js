/**
 * SearchBox (i18n-ready)
 *
 * @package EventKoi
 */

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  normalizeTimeZone,
  resolveWpTimeFormat,
  toWpDate,
  wpToLuxonFormat,
} from "@/lib/date-utils";
import { cn } from "@/lib/utils";
import { __, _n, sprintf } from "@wordpress/i18n";
import { Loader2, Search } from "lucide-react";
import { DateTime } from "luxon";
import { useEffect, useRef, useState } from "react";
import { toLocaleTag } from "@/lib/locale-tag";
import { localizeMeridiem } from "@/lib/meridiem";

function isTruthy(value) {
  return value === true || value === 1 || value === "1" || value === "true";
}

function hasExplicitValue(value) {
  return value !== undefined && value !== null && value !== "";
}

function isAllDayEvent(event) {
  const firstRule = Array.isArray(event?.recurrence_rules)
    ? event.recurrence_rules[0]
    : null;
  const firstDay = Array.isArray(event?.event_days) ? event.event_days[0] : null;

  return (
    isTruthy(event?.allDay) ||
    isTruthy(event?.all_day) ||
    isTruthy(firstRule?.all_day) ||
    isTruthy(firstDay?.all_day)
  );
}

function normalizeZone(zone) {
  const normalized = normalizeTimeZone(zone || "UTC");
  return DateTime.now().setZone(normalized).isValid ? normalized : "UTC";
}

function getEventPageUrl(event, timezone) {
  const source = event?.url || "";

  if (!source) {
    return "";
  }

  try {
    const url = new URL(source, window.location.href);

    url.searchParams.set("tz", normalizeZone(timezone));
    return url.toString();
  } catch {
    return source;
  }
}

function parseSearchDate(value, zone) {
  if (!value) {
    return null;
  }

  const raw = String(value);
  const dt = /^\d{4}-\d{2}-\d{2}$/.test(raw)
    ? DateTime.fromISO(raw, { zone })
    : DateTime.fromISO(raw, { zone: "utc" }).setZone(zone);

  return dt.isValid ? dt : null;
}

function getAllDayDisplayEnd(start, rawEnd, realEnd, options = {}) {
  if (options?.preserveDateOnlyRange) {
    const explicitEnd = realEnd?.isValid
      ? realEnd
      : rawEnd?.isValid
      ? rawEnd
      : null;
    return explicitEnd && explicitEnd >= start ? explicitEnd : start;
  }

  if (realEnd?.isValid) {
    const durationMs = realEnd.toMillis() - start.toMillis();
    return durationMs > 0 && durationMs <= 24 * 60 * 60 * 1000
      ? start
      : realEnd;
  }

  if (!rawEnd?.isValid) {
    return null;
  }

  const durationMs = rawEnd.toMillis() - start.toMillis();
  if (durationMs > 0 && durationMs <= 24 * 60 * 60 * 1000) {
    return start;
  }

  return rawEnd.hasSame(start, "day") ? rawEnd : rawEnd.minus({ days: 1 });
}

function formatSearchDate(event, timezone, timeFormat) {
  const params = typeof eventkoi_params !== "undefined" ? window.eventkoi_params : {};
  const locale = toLocaleTag(params.locale);
  const dateFormat = wpToLuxonFormat(params.date_format || "F j, Y");
  const timePreference = timeFormat || params.time_format || "12";
  const wpTimeFormat = resolveWpTimeFormat(timePreference, params);
  const luxonTimeFormat = wpToLuxonFormat(wpTimeFormat);

  const formatTime = (dt) => {
    let formatted = dt.toFormat(luxonTimeFormat);

    formatted = localizeMeridiem(formatted, wpTimeFormat);

    return formatted;
  };

  if (isAllDayEvent(event)) {
    const allDayZone = normalizeZone(
      event?.all_day_timezone || event?.allDayTimezone || timezone
    );
    const start = parseSearchDate(
      event?.all_day_start_date || event?.start_date || event?.start,
      allDayZone
    )?.setLocale(locale);
    const realEnd = parseSearchDate(
      event?.all_day_end_date || event?.end_real,
      allDayZone
    )?.setLocale(locale);
    const rawEnd = parseSearchDate(
      event?.all_day_end_date || event?.end,
      allDayZone
    )?.setLocale(locale);

    if (!start?.isValid) {
      return {
        visible: "",
        screenReader: "",
      };
    }

    const displayEnd = getAllDayDisplayEnd(start, rawEnd, realEnd, {
      preserveDateOnlyRange: hasExplicitValue(event?.all_day_end_date),
    });
    const formattedStart = toWpDate(start, dateFormat);
    const formattedEnd =
      displayEnd?.isValid && !displayEnd.hasSame(start, "day")
        ? toWpDate(displayEnd, dateFormat)
        : "";
    const formatted = formattedEnd
      ? `${formattedStart} – ${formattedEnd}`
      : formattedStart;

    return {
      visible: formatted,
      screenReader: formatted,
    };
  }

  const formatDateTime = (dt) => `${toWpDate(dt, dateFormat)}, ${formatTime(dt)}`;

  const value = event?.start_real || event?.start_date || event?.start;
  const endValue = event?.end_real || event?.end_date || event?.end;
  const displayZone = normalizeZone(timezone);
  const dt = parseSearchDate(value, displayZone);
  const localized = dt?.isValid ? dt.setLocale(locale) : null;

  if (!localized) {
    return {
      visible: "",
      screenReader: "",
    };
  }

  const end = parseSearchDate(endValue, displayZone);
  const localizedEnd = end?.isValid ? end.setLocale(locale) : null;
  const startDisplay = formatDateTime(localized);
  const endDisplay =
    localizedEnd && localizedEnd > localized
      ? localizedEnd.hasSame(localized, "day")
        ? formatTime(localizedEnd)
        : formatDateTime(localizedEnd)
      : "";
  const display = endDisplay ? `${startDisplay} – ${endDisplay}` : startDisplay;

  return {
    visible: display,
    screenReader: display,
  };
}

export function SearchBox({
  inputRef,
  search,
  setSearch,
  open,
  setOpen,
  events,
  filteredResults,
  paginatedResults,
  totalPages,
  page,
  setPage,
  timezone,
  timeFormat,
  setSearchOpen,
  searchScope,
  onSearchScopePrev,
  onSearchScopeNext,
  searching = false,
}) {
  const isLoading = events === undefined || events === null;
  const isEmpty = !isLoading && events.length === 0;
  const containerRef = useRef(null);
  // Which result the arrow keys are on. -1 means none: focus stays in the
  // input the whole time and aria-activedescendant points at the option.
  const [activeIndex, setActiveIndex] = useState(-1);
  // The parent passes null until a search has run.
  const results = Array.isArray(paginatedResults) ? paginatedResults : [];
  const resultKey = results.map((event) => event.id).join(",");
  useEffect(() => {
    setActiveIndex(-1);
  }, [resultKey, open]);
  const optionId = (event) => `event-search-option-${event.id}`;
  const activeEvent =
    open && search && activeIndex >= 0 ? results[activeIndex] || null : null;
  useEffect(() => {
    if (activeEvent) {
      document
        .getElementById(`event-search-option-${activeEvent.id}`)
        ?.scrollIntoView({ block: "nearest" });
    }
  }, [activeEvent]);
  const openEventInNewTab = (event) => {
    if (!event?.url) {
      return;
    }

    window.open(getEventPageUrl(event, timezone), "_blank", "noopener,noreferrer");
    setOpen(false);
    setSearchOpen?.(false);
  };

  // Close the results popover on Escape or any click outside it. These are
  // document-level so they fire even when focus has moved onto a result item
  // (where the input's own onKeyDown/onBlur no longer run).
  useEffect(() => {
    if (!open) {
      return;
    }

    const close = () => {
      setOpen(false);
      setSearchOpen?.(false);
    };
    const onKeyDown = (event) => {
      if (event.key === "Escape") {
        close();
      }
    };
    const onPointerDown = (event) => {
      const box = containerRef.current;

      // The toolbar renders one search box per layout and hides the others.
      // Only the visible one may decide what counts as a click outside.
      if (box?.getClientRects().length && !box.contains(event.target)) {
        close();
      }
    };

    document.addEventListener("keydown", onKeyDown);
    document.addEventListener("mousedown", onPointerDown);
    document.addEventListener("touchstart", onPointerDown);

    return () => {
      document.removeEventListener("keydown", onKeyDown);
      document.removeEventListener("mousedown", onPointerDown);
      document.removeEventListener("touchstart", onPointerDown);
    };
  }, [open, setOpen, setSearchOpen]);

  return (
    <div
      ref={containerRef}
      className="eventkoi-calendar-search relative w-full min-w-0"
      aria-busy={isLoading || searching}
    >
      {/* Hidden accessible label */}
      <label htmlFor="event-search" className="sr-only">
        {__("Search events", "eventkoi-lite")}
      </label>

      <Input
        id="event-search"
        ref={inputRef}
        type="search"
        placeholder={__("Search events…", "eventkoi-lite")}
        aria-label={__("Search events", "eventkoi-lite")}
        role="combobox"
        aria-expanded={open}
        aria-controls="event-search-listbox"
        aria-autocomplete="list"
        aria-activedescendant={activeEvent ? optionId(activeEvent) : undefined}
        value={search}
        onFocus={() => setOpen(true)}
        onBlur={(e) => {
          const related = e.relatedTarget;
          const isStillInsidePopover =
            related && e.currentTarget.parentNode?.contains(related);

          if (isStillInsidePopover) return;

          setTimeout(() => {
            setOpen(false);
            setSearchOpen?.(false);
          }, 150);
        }}
        onKeyDown={(e) => {
          if (e.key === "Escape") {
            // First close the results only, and stay in the box.
            if (open && search) {
              e.preventDefault();
              e.stopPropagation();
              setOpen(false);
              return;
            }
            setOpen(false);
            setSearchOpen?.(false);
            e.currentTarget.blur();
            return;
          }

          const count = results.length;

          if (e.key === "ArrowDown" && search && count > 0) {
            e.preventDefault();
            setOpen(true);
            setActiveIndex((index) => (index + 1) % count);
            return;
          }

          if (e.key === "ArrowUp" && search && count > 0) {
            e.preventDefault();
            setOpen(true);
            setActiveIndex((index) => (index <= 0 ? count - 1 : index - 1));
            return;
          }

          if (e.key === "Enter" && open && search && activeEvent) {
            e.preventDefault();
            openEventInNewTab(activeEvent);
          }
        }}
        onChange={(e) => {
          setSearch(e.target.value);
          setOpen(true);
        }}
        className="eventkoi-calendar-search-input ps-9 h-10 w-full min-w-0 shadow-none border border-solid border-border box-border rounded disabled:bg-background"
        autoComplete="off"
        // Only disable while the calendar is still loading. Never disable for an
        // empty result set: before any term is typed `events` is just the visible
        // month, and a month with no events must still let a visitor search,
        // since a search runs across every month once a term is present.
        // Disabling mid-type would also blur the focused input and drop every
        // keystroke after the first.
        disabled={isLoading}
      />

      {/* Icon */}
      <span
        aria-hidden="true"
        className="absolute inset-y-0 start-3 flex items-center text-muted-foreground pointer-events-none"
      >
        {isLoading || searching ? (
          <Loader2 className="w-4 h-4 animate-spin" />
        ) : (
          <Search className="w-4 h-4" />
        )}
      </span>

      {/* Live region for loading/empty states */}
      <div className="sr-only" role="status">
        {isLoading
          ? __("Loading events...", "eventkoi-lite")
          : searching
          ? __("Searching...", "eventkoi-lite")
          : isEmpty
          ? __("No events found.", "eventkoi-lite")
          : sprintf(
              /* translators: %d: number of events found */
              _n("%d event found.", "%d events found.", filteredResults.length, "eventkoi-lite"),
              filteredResults.length
            )}
      </div>

      {open && search && (
        <div
          className={cn(
            "absolute z-50 left-0 top-12 w-full flex flex-col overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md border-border border-solid",
            "max-h-[400px] h-auto"
          )}
        >
          <div className="p-2 max-h-[400px] overflow-x-hidden overflow-y-auto overscroll-contain">
            {searchScope ? (
              <div className="px-2 pb-2 text-xs text-muted-foreground">
                {searchScope}
              </div>
            ) : null}

            {filteredResults.length === 0 && searching ? (
              <div className="p-4 text-muted-foreground text-sm">
                {__("Searching...", "eventkoi-lite")}
              </div>
            ) : filteredResults.length === 0 ? (
              <div className="p-4 text-center text-muted-foreground text-sm">
                {__("No events found.", "eventkoi-lite")}
              </div>
            ) : (
              // The listbox holds the options and nothing else, and carries
              // the id the input points at with aria-controls.
              <div
                id="event-search-listbox"
                role="listbox"
                aria-label={__("Search results", "eventkoi-lite")}
              >
              {results.map((event, index) => {
                const formatted = formatSearchDate(event, timezone, timeFormat);
                const isActive = index === activeIndex;

                return (
                  <div
                    key={event.id}
                    id={optionId(event)}
                    role="option"
                    aria-selected={isActive}
                    // Keep focus in the input: a mousedown would blur it and
                    // close the list before the click lands.
                    onMouseDown={(e) => e.preventDefault()}
                    onMouseEnter={() => setActiveIndex(index)}
                    onClick={() => openEventInNewTab(event)}
                    className={cn(
                      "grid gap-1 p-2 cursor-pointer text-sm text-foreground rounded-md hover:!bg-accent",
                      isActive && "!bg-accent"
                    )}
                  >
                    <span className="font-normal block">
                      {formatted.visible}
                    </span>
                    <span className="font-medium">{event.title}</span>
                    <span className="sr-only">
                      {__("Opens in a new tab", "eventkoi-lite")}
                    </span>
                  </div>
                );
              })}
              </div>
            )}

            {/* Pagination footer: page navigation plus month navigation. Kept
                outside the empty/results branch so visitors can jump to another
                month even when the current month has no matching events. */}
            {totalPages > 1 || onSearchScopePrev || onSearchScopeNext ? (
              <div className="mt-2 grid gap-2 border-t border-solid border-border px-2 pt-2 text-xs text-muted-foreground">
                {totalPages > 1 ? (
                  <div className="flex items-center justify-between">
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setPage((p) => Math.max(0, p - 1))}
                      disabled={page === 0}
                      aria-label={__("Previous page", "eventkoi-lite")}
                      aria-disabled={page === 0}
                      className="cursor-pointer box-border border-none text-foreground bg-transparent shadow-none"
                    >
                      {__("Prev", "eventkoi-lite")}
                    </Button>

                    <span aria-live="polite">
                      {sprintf(
                        __("Page %1$d of %2$d", "eventkoi-lite"),
                        page + 1,
                        totalPages
                      )}
                    </span>

                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() =>
                        setPage((p) => Math.min(totalPages - 1, p + 1))
                      }
                      disabled={page >= totalPages - 1}
                      aria-label={__("Next page", "eventkoi-lite")}
                      aria-disabled={page >= totalPages - 1}
                      className="cursor-pointer box-border border-none text-foreground bg-transparent shadow-none"
                    >
                      {__("Next", "eventkoi-lite")}
                    </Button>
                  </div>
                ) : null}

                {onSearchScopePrev || onSearchScopeNext ? (
                  <div className="flex items-center justify-between">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={onSearchScopePrev}
                      disabled={!onSearchScopePrev}
                      aria-label={__("Search previous month", "eventkoi-lite")}
                      className="cursor-pointer box-border border-none bg-transparent px-0 text-foreground shadow-none"
                    >
                      {__("Previous month", "eventkoi-lite")}
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={onSearchScopeNext}
                      disabled={!onSearchScopeNext}
                      aria-label={__("Search next month", "eventkoi-lite")}
                      className="cursor-pointer box-border border-none bg-transparent px-0 text-foreground shadow-none"
                    >
                      {__("Next month", "eventkoi-lite")}
                    </Button>
                  </div>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      )}
    </div>
  );
}
