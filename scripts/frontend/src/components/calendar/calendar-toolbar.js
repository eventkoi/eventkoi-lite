import {
  getCalendarZone,
  isSameCalendarMonth,
  toCalendarDate,
} from "@/lib/calendar-zone";
import { DateTime } from "luxon";
import { ToolbarDesktop } from "@/components/calendar/toolbar-desktop";
import { ToolbarMobile } from "@/components/calendar/toolbar-mobile";
import { __, sprintf } from "@wordpress/i18n";
import { useEffect, useRef, useState } from "react";
import { toLocaleTag } from "@/lib/locale-tag";

const MAX_RESULTS = 10;
// Below this width the calendar gets the stacked phone toolbar.
const PHONE_TOOLBAR_MAX = 600;

export function CalendarToolbar({
  listNavigated = true,
  calendar,
  calendarApi,
  currentDate,
  setCurrentDate,
  view,
  setView,
  display,
  setDisplay,
  visibleViews,
  search,
  setSearch,
  events,
  globalSearch = false,
  searching = false,
  timezone,
  timeFormat,
  feedUrl,
  feedWebcal,
}) {
  const [open, setOpen] = useState(false);
  const [page, setPage] = useState(0);
  const inputRef = useRef(null);
  const wrapRef = useRef(null);
  const [isPhoneWidth, setIsPhoneWidth] = useState(
    () => typeof window !== "undefined" && window.innerWidth < PHONE_TOOLBAR_MAX
  );

  useEffect(() => {
    const node = wrapRef.current;
    if (!node || typeof ResizeObserver === "undefined") {
      return undefined;
    }

    const observer = new ResizeObserver((entries) => {
      const width = entries[0]?.contentRect?.width || 0;
      if (width > 0) {
        setIsPhoneWidth(width < PHONE_TOOLBAR_MAX);
      }
    });

    observer.observe(node);

    return () => observer.disconnect();
  }, []);

  // In global-search mode `events` is already the backend's matched set (across
  // all dates), so use it as-is. Otherwise filter the visible month's events.
  const filteredResults = !search
    ? []
    : globalSearch
      ? events
      : events.filter((event) => {
          const q = search.toLowerCase();
          return (
            event.title?.toLowerCase().includes(q) ||
            event.excerpt?.toLowerCase().includes(q) ||
            event.description?.toLowerCase().includes(q) ||
            event.location?.toLowerCase().includes(q)
          );
        });

  const totalPages = Math.ceil(filteredResults.length / MAX_RESULTS);
  const paginatedResults = filteredResults.slice(
    page * MAX_RESULTS,
    (page + 1) * MAX_RESULTS
  );
  // Global search spans all months, so it is never month-scoped.
  const isMonthScopedSearch =
    !globalSearch &&
    (String(view || "").startsWith("timeGrid") ||
      String(view || "").startsWith("dayGrid"));
  const searchScopeDate =
    currentDate instanceof Date && !Number.isNaN(currentDate.getTime())
      ? currentDate
      : calendarApi?.getDate?.() || new Date();
  const searchScopeMonth = new Intl.DateTimeFormat(
    toLocaleTag(window.eventkoi_params?.locale),
    {
      month: "long",
      year: "numeric",
      timeZone: getCalendarZone(calendarApi, timezone),
    }
  ).format(searchScopeDate);
  const searchScope = isMonthScopedSearch
    ? sprintf(
        /* translators: %s: month and year, for example May 2026. */
        __("Search results for %s.", "eventkoi-lite"),
        searchScopeMonth
      )
    : "";
  const moveSearchScopeMonth = (direction) => {
    if (!calendarApi || !isMonthScopedSearch) {
      return;
    }

    const base = calendarApi.getDate?.() || searchScopeDate;
    const target = DateTime.fromJSDate(base, {
      zone: getCalendarZone(calendarApi, timezone),
    })
      .startOf("month")
      .plus({ months: direction })
      .toJSDate();
    calendarApi.gotoDate(target);
    setCurrentDate(target);
    setPage(0);
  };

  useEffect(() => setPage(0), [search, searchScope]);

  const isTodayInRange = (() => {
    // The list opens on what is coming up, which is where Today leads.
    // A calendar set to open on another month still shows that month's name.
    if (display === "list") {
      const zone = getCalendarZone(calendarApi, timezone);
      const shown = toCalendarDate(currentDate, zone);
      return (
        !listNavigated &&
        (!shown || isSameCalendarMonth(shown, new Date(), zone))
      );
    }
    if (!calendarApi) return false;
    const start = calendarApi.view?.currentStart;
    const end = calendarApi.view?.currentEnd;
    const today = new Date();
    return start <= today && today <= end;
  })();

  const props = {
    searching,
    calendar,
    calendarApi,
    currentDate,
    setCurrentDate,
    view,
    setView,
    display,
    setDisplay,
    visibleViews,
    isTodayInRange,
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
    searchScope,
    onSearchScopePrev: isMonthScopedSearch
      ? () => moveSearchScopeMonth(-1)
      : undefined,
    onSearchScopeNext: isMonthScopedSearch
      ? () => moveSearchScopeMonth(1)
      : undefined,
    inputRef,
    feedUrl,
    feedWebcal,
  };

  // One toolbar, laid out for the room the calendar itself has (a narrow
  // column on a desktop page gets the phone layout, a wide tablet does not).
  return (
    <div ref={wrapRef} className="eventkoi-calendar-toolbar-wrap w-full min-w-0">
      {isPhoneWidth ? <ToolbarMobile {...props} /> : <ToolbarDesktop {...props} />}
    </div>
  );
}
