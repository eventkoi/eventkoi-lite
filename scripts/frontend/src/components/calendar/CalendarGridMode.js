"use client";

import { EventPopover } from "@/components/calendar/EventPopover";
import { toGridLocale } from "@/lib/locale-tag";
import {
  getHourMeridiem,
  hasLeadingMeridiem,
  localizeMeridiem,
  withMeridiem,
} from "@/lib/meridiem";
import { watchPlainCalendarLinks } from "@/lib/calendar-plain-links";
import { Skeleton } from "@/components/ui/skeleton";
import { resolveWpTimeFormat, wpToLuxonFormat } from "@/lib/date-utils";
import { formatDate } from "@fullcalendar/core";
import allLocales from "@fullcalendar/core/locales-all";
import dayGridPlugin from "@fullcalendar/daygrid";
import listPlugin from "@fullcalendar/list";
import luxonPlugin from "@fullcalendar/luxon3";
import FullCalendar from "@fullcalendar/react";
import timeGridPlugin from "@fullcalendar/timegrid";
import { __, sprintf } from "@wordpress/i18n";
import { accessibleCalendarColor } from "@/lib/readable-text";
import { DateTime } from "luxon";
import { useEffect, useRef, useState } from "react";

// Week and day views leave the corner cell above the times as an empty,
// hidden header. Name it so it reads as the header of the time column.
function nameTimeAxisHeader(root) {
  root?.querySelectorAll?.("th.fc-timegrid-axis").forEach((cell) => {
    cell.removeAttribute("aria-hidden");
    if (cell.querySelector(".ek-sr-time")) return;
    const text = document.createElement("span");
    text.className = "ek-sr-time";
    text.textContent = __("Time", "eventkoi-lite");
    Object.assign(text.style, {
      position: "absolute",
      width: "1px",
      height: "1px",
      margin: "-1px",
      overflow: "hidden",
      clip: "rect(0, 0, 0, 0)",
      whiteSpace: "nowrap",
    });
    cell.appendChild(text);
  });
}

const days = {
  sunday: 0,
  monday: 1,
  tuesday: 2,
  wednesday: 3,
  thursday: 4,
  friday: 5,
  saturday: 6,
};

const wpLocale =
  typeof window !== "undefined" && window.eventkoi_params
    ? window.eventkoi_params.locale
    : "en";

const localeToUse = toGridLocale(
  wpLocale,
  allLocales.map((locale) => locale.code)
);

const getDisplayTimezoneForUrl = (timezone, calendarTimeZone) => {
  if (timezone === "local") {
    return (
      Intl.DateTimeFormat().resolvedOptions().timeZone ||
      calendarTimeZone ||
      "UTC"
    );
  }

  return calendarTimeZone || timezone || window.eventkoi_params?.timezone || "UTC";
};

const getEventUrlWithTimezone = (url, timezone, calendarTimeZone) => {
  if (!url) {
    return url;
  }

  try {
    const nextUrl = new URL(url, window.location.href);
    nextUrl.searchParams.set(
      "tz",
      getDisplayTimezoneForUrl(timezone, calendarTimeZone)
    );
    return nextUrl.toString();
  } catch {
    return url;
  }
};

// Google-Calendar-style cascade for overlapping events in week/day view.
// FullCalendar's default splits overlappers into equal-width side-by-side
// columns. We instead let each subsequent overlapper take a generous left
// indent (so the underlying event's left half stays readable) while still
// extending to the column's right edge. With rounded corners + shadow on
// the overlapper, the stack reads as separate floating cards.
const cascadeTimegridColumn = (col) => {
  const harnesses = Array.from(
    col.querySelectorAll(":scope > .fc-timegrid-event-harness")
  );
  if (harnesses.length < 2) {
    harnesses.forEach((h) => {
      h.style.insetInlineStart = "0";
      h.style.insetInlineEnd = "0";
      h.style.zIndex = "1";
      h.classList.remove("ek-cascade-overlap");
    });
    return;
  }

  const colWidth = col.getBoundingClientRect().width || 200;

  const rects = harnesses.map((el) => {
    const top = parseFloat(el.style.top) || 0;
    const bottomCss = parseFloat(el.style.bottom);
    const heightCss = parseFloat(el.style.height);
    let bottom;
    if (Number.isFinite(bottomCss)) {
      const parentH = el.parentElement?.getBoundingClientRect().height || 0;
      bottom = parentH - bottomCss;
    } else if (Number.isFinite(heightCss)) {
      bottom = top + heightCss;
    } else {
      const r = el.getBoundingClientRect();
      bottom = top + r.height;
    }
    return { el, top, bottom };
  });

  rects.sort((a, b) => a.top - b.top || a.bottom - b.bottom);

  const active = [];
  let maxLevel = 0;
  rects.forEach((r) => {
    for (let i = active.length - 1; i >= 0; i--) {
      if (active[i].bottom <= r.top + 0.5) active.splice(i, 1);
    }
    const used = new Set(active.map((a) => a.level));
    let level = 0;
    while (used.has(level)) level++;
    r.level = level;
    if (level > maxLevel) maxLevel = level;
    active.push({ bottom: r.bottom, level });
  });

  // Scale the per-level indent to the cascade depth so the deepest card
  // still has at least MIN_VISIBLE width. For a 2-event stack this falls
  // out to ~45% of the column; deeper stacks use a smaller step so the
  // bottom card isn't crushed.
  const MIN_VISIBLE = 56;
  const idealForDepth =
    maxLevel > 0 ? (colWidth - MIN_VISIBLE) / maxLevel : colWidth * 0.45;
  const gutter = Math.max(
    20,
    Math.min(idealForDepth, colWidth * 0.45, 140)
  );

  rects.forEach((r) => {
    r.el.style.insetInlineStart = `${r.level * gutter}px`;
    r.el.style.insetInlineEnd = "0";
    r.el.style.zIndex = String(r.level + 1);
    if (r.level > 0) {
      r.el.classList.add("ek-cascade-overlap");
    } else {
      r.el.classList.remove("ek-cascade-overlap");
    }
  });
};

// Week cards show as many title lines as fit under the time. Below 60px there
// is no room for a time, and below 30px a name would break letter by letter.
const markTimegridCards = (root) => {
  root.querySelectorAll(".fc-timegrid-event").forEach((card) => {
    const width = card.offsetWidth;
    card.classList.toggle("ek-narrow-card", width > 0 && width < 60);
    const title = card.querySelector(".fc-event-title");
    if (!title || card.classList.contains("fc-timegrid-event-short")) return;
    const time = width < 60 ? null : card.querySelector(".fc-event-time");
    const line = parseFloat(window.getComputedStyle(title).lineHeight) || 17;
    const room = card.offsetHeight - (time?.offsetHeight || 0) - 9;
    const lines = width < 30 ? 1 : Math.max(1, Math.floor(room / line));
    card.style.setProperty("--ek-title-lines", String(lines));
  });
};

const cascadeTimegrid = (root) => {
  const scope = root || document;
  scope
    .querySelectorAll(".fc-timegrid-col-events")
    .forEach(cascadeTimegridColumn);
  markTimegridCards(scope);
};

// The hours can only scroll down to the start hour when the room they get is no
// taller than the hours left in the day. Themes with short hour rows leave more
// room than that, which showed a strip of the hour before. Returns the grid
// height at which the last hour ends at the bottom, or null when unknown.
const ALL_DAY_ROW = 36;
const heightEndingAtMidnight = (root, startTime) => {
  const body = root?.querySelector(".fc-timegrid-body");
  const scroller = body?.closest(".fc-scroller");
  const [hour, minute] = startTime.split(":").map(Number);
  if (!scroller?.clientHeight || !Number.isFinite(hour + minute)) {
    return null;
  }
  const hoursLeft = body.offsetHeight * (1 - (hour * 60 + minute) / 1440);
  const allDay =
    root.querySelector(".fc-timegrid .fc-daygrid-body")?.offsetHeight || 0;
  // Count the all-day row at its empty size, so the calendar keeps one height
  // from week to week.
  const aroundHours =
    root.offsetHeight -
    scroller.clientHeight -
    Math.max(0, allDay - ALL_DAY_ROW);

  return Math.floor(aroundHours + hoursLeft) - 2;
};

// Whether a language puts a word for am or pm in its times by itself.
const hasDayPeriod = (locale, date) => {
  try {
    return new Intl.DateTimeFormat(locale, { hour: "numeric", hour12: true })
      .formatToParts(date)
      .some(({ type }) => type === "dayPeriod");
  } catch {
    return false;
  }
};

// "12:30pm" may wrap before "pm" where a phone-width day is too narrow for it.
const breakBeforeMeridiem = (text) => {
  const parts = /^(.*\d)\s?([ap]m)$/i.exec(text);

  return parts ? (
    <>
      {parts[1]}
      <wbr />
      {parts[2]}
    </>
  ) : (
    text
  );
};

// FullCalendar keeps room for the browser's normal scrollbar, but ours is
// slimmer, which left an empty lane beside the last day. The stylesheet fills
// it using the width the scrollbar really takes.
const measureScrollLane = (root) => {
  const scroller = root
    .querySelector(".fc-timegrid-body")
    ?.closest(".fc-scroller");
  if (scroller) {
    root.style.setProperty(
      "--ek-scroll-lane",
      `${scroller.offsetWidth - scroller.clientWidth}px`
    );
  }
};

export function CalendarGridMode({
  descriptionSource,
  calendarRef,
  events,
  view,
  timezone,
  setCurrentDate,
  lastRangeRef,
  loadEventsForView,
  loading = false,
  selectedEvent,
  setSelectedEvent,
  anchorPos,
  setAnchorPos,
  ignoreNextOutsideClick,
  calendar,
  isEmpty,
  eventColor,
  timeFormat,
  startday,
  initialDate,
  onApiChange,
}) {
  // Months already in memory open at once, so only a real wait is shown.
  const [showLoading, setShowLoading] = useState(false);
  useEffect(() => {
    if (!loading) {
      setShowLoading(false);
      return undefined;
    }
    const timer = window.setTimeout(() => setShowLoading(true), 250);
    return () => window.clearTimeout(timer);
  }, [loading]);

  const resolvedLocalTz =
    typeof window !== "undefined"
      ? Intl.DateTimeFormat().resolvedOptions().timeZone
      : null;
  const calendarTimeZone =
    timezone === "local"
      ? resolvedLocalTz || "UTC"
      : timezone && timezone !== "local"
      ? timezone
      : null;
  const displayTimezoneKey = calendarTimeZone || timezone || "UTC";
  const previousTimezoneRef = useRef(displayTimezoneKey);
  const cascadeScheduledRef = useRef(false);
  const gridWrapRef = useRef(null);

  useEffect(() => watchPlainCalendarLinks(gridWrapRef.current), [isEmpty]);

  // A page builder's phone column can be under 300px wide, which leaves each
  // day under 45px: "MON" and "TUE" then run into each other. Below 360px the
  // day headers fall back to one letter, the way phone calendars do.
  const [compactHeaders, setCompactHeaders] = useState(false);
  useEffect(() => {
    const root = calendarRef?.current?.elRef?.current;
    if (!root || typeof ResizeObserver === "undefined") {
      return undefined;
    }
    const update = () => {
      const width = root.offsetWidth;
      setCompactHeaders(width > 0 && width < 360);
      root.classList.toggle("ek-grid-medium", width > 0 && width <= 520);
      root.classList.toggle("ek-grid-narrow", width > 0 && width <= 400);
      root.classList.toggle("ek-grid-tiny", width > 0 && width <= 300);
      measureScrollLane(root);
    };
    update();
    const observer = new ResizeObserver(update);
    observer.observe(root);
    return () => observer.disconnect();
  }, [calendarRef, view]);
  const scheduleCascade = () => {
    if (cascadeScheduledRef.current) return;
    cascadeScheduledRef.current = true;
    requestAnimationFrame(() => {
      cascadeScheduledRef.current = false;
      const root = calendarRef?.current?.elRef?.current || document;
      cascadeTimegrid(root);
    });
  };
  const resolvedWpTimeFormat = resolveWpTimeFormat(timeFormat);
  const formatWpTime = (dt) => {
    if (!dt?.isValid) {
      return "";
    }

    let formatted = dt
      .setLocale(localeToUse)
      .toFormat(wpToLuxonFormat(resolvedWpTimeFormat));

    formatted = localizeMeridiem(formatted, resolvedWpTimeFormat);

    return formatted;
  };
  const formatCalendarTime = (date, dateStr) => {
    let dt = dateStr ? DateTime.fromISO(dateStr, { setZone: true }) : null;

    if (!dt?.isValid && date instanceof Date) {
      dt = DateTime.fromJSDate(date, { zone: calendarTimeZone || "UTC" });
    }

    if (!dt?.isValid) {
      return "";
    }

    if (calendarTimeZone) {
      dt = dt.setZone(calendarTimeZone);
    }

    return formatWpTime(dt);
  };
  const shouldShowEventEndTime = (arg) => {
    return (
      arg.view?.type?.startsWith("timeGrid") &&
      arg.event?.start instanceof Date &&
      arg.event?.end instanceof Date &&
      arg.event.end > arg.event.start
    );
  };
  const getCalendarDateKey = (date, dateStr) => {
    let dt = dateStr ? DateTime.fromISO(dateStr, { setZone: true }) : null;
    if (!dt?.isValid && date instanceof Date) {
      dt = DateTime.fromJSDate(date, { zone: calendarTimeZone || "UTC" });
    }
    if (!dt?.isValid) {
      return "";
    }
    return (calendarTimeZone ? dt.setZone(calendarTimeZone) : dt).toISODate();
  };
  const isTimedMultiDayEvent = (arg) => {
    if (!shouldShowEventEndTime(arg)) {
      return false;
    }
    const startKey = getCalendarDateKey(arg.event.start, arg.event.startStr);
    const endKey = getCalendarDateKey(arg.event.end, arg.event.endStr);
    return !!startKey && !!endKey && startKey !== endKey;
  };
  const formatCalendarEndDay = (date, dateStr) => {
    let dt = dateStr ? DateTime.fromISO(dateStr, { setZone: true }) : null;
    if (!dt?.isValid && date instanceof Date) {
      dt = DateTime.fromJSDate(date, { zone: calendarTimeZone || "UTC" });
    }
    if (!dt?.isValid) {
      return "";
    }
    if (calendarTimeZone) {
      dt = dt.setZone(calendarTimeZone);
    }
    return dt.setLocale(localeToUse).toFormat("ccc");
  };
  const toCalendarDateTime = (date, dateStr) => {
    let dt = dateStr ? DateTime.fromISO(dateStr, { setZone: true }) : null;
    if (!dt?.isValid && date instanceof Date) {
      dt = DateTime.fromJSDate(date, { zone: calendarTimeZone || "UTC" });
    }
    if (!dt?.isValid) {
      return null;
    }
    return calendarTimeZone ? dt.setZone(calendarTimeZone) : dt;
  };
  // Google-style compact time formatter for week-view tile labels.
  // 12h: "9 – 11am", "1:30 – 3pm", "11am – 2pm" (drops :00, drops first
  // period when both endpoints share one). 24h must never emit a bare hour:
  // "15" has nothing marking it as a time, so on French sites it read as a
  // count of events instead of 3pm. French gets its own convention ("15h",
  // "18h30"); other 24h locales keep the minutes ("15:00", "18:30").
  const isFrenchLocale = /^fr/i.test(localeToUse);
  const formatCompactTime = (dt) => {
    if (!dt) return "";
    const m = dt.minute;
    const mm = String(m).padStart(2, "0");
    if (timeFormat === "24") {
      if (isFrenchLocale) {
        return `${dt.hour}h${m === 0 ? "" : mm}`;
      }
      return `${String(dt.hour).padStart(2, "0")}:${mm}`;
    }
    const h12 = ((dt.hour + 11) % 12) + 1;
    return `${h12}${m === 0 ? "" : `:${mm}`}`;
  };
  const formatCompactRange = (start, end) => {
    const sStr = formatCompactTime(start);
    const eStr = formatCompactTime(end);
    if (timeFormat === "24") {
      return `${sStr} – ${eStr}`;
    }
    const startTime = withMeridiem(sStr, start.hour, resolvedWpTimeFormat);
    const endTime = withMeridiem(eStr, end.hour, resolvedWpTimeFormat);
    if (start.hour < 12 === end.hour < 12) {
      return hasLeadingMeridiem(resolvedWpTimeFormat)
        ? `${startTime} – ${eStr}`
        : `${sStr} – ${endTime}`;
    }
    return `${startTime} – ${endTime}`;
  };
  const formatCompactStart = (dt) => {
    const core = formatCompactTime(dt);
    if (timeFormat === "24") return core;
    return withMeridiem(core, dt.hour, resolvedWpTimeFormat);
  };
  const formatCalendarTimeRange = (arg) => {
    const startDt = toCalendarDateTime(arg.event.start, arg.event.startStr);
    if (!startDt) {
      return "";
    }

    const isDayGrid = arg.view?.type?.startsWith("dayGrid");

    if (!shouldShowEventEndTime(arg)) {
      // Compact start time in month/list dot events so narrow cells
      // don't truncate the title.
      if (isDayGrid) {
        return formatCompactStart(startDt);
      }
      return formatCalendarTime(arg.event.start, arg.event.startStr);
    }

    const endDt = toCalendarDateTime(arg.event.end, arg.event.endStr);
    if (!endDt) {
      return formatCalendarTime(arg.event.start, arg.event.startStr);
    }

    // Google-style multi-day display: start segment shows the full range
    // including the end weekday ("3am – Sun 8pm"). Middle segments carry a
    // "Full day" label so all-day-height spans do not look like missing data.
    if (isTimedMultiDayEvent(arg)) {
      const isStartSegment = arg.isStart !== false;
      const isEndSegment = arg.isEnd !== false;
      if (!isStartSegment) {
        if (isEndSegment) {
          return sprintf(
            /* translators: %s: event end time. */
            __("Until %s", "eventkoi-lite"),
            formatCompactStart(endDt)
          );
        }

        return __("Full day", "eventkoi-lite");
      }
      const endDay = formatCalendarEndDay(arg.event.end, arg.event.endStr);
      const startPart = formatCompactStart(startDt);
      const endPart = formatCompactStart(endDt);
      return endDay
        ? `${startPart} – ${endDay} ${endPart}`
        : `${startPart} – ${endPart}`;
    }

    return formatCompactRange(startDt, endDt);
  };
  const renderEventContent = (arg) => {
    const title = arg.event?.title || "";
    // Only emit the colored dot in dayGrid (month) view where events
    // render as "dot + text" on a white background. In timeGrid the
    // whole event is already filled with the calendar's color, so a
    // dot is redundant and just eats horizontal space.
    const isTimeGrid = arg.view?.type?.startsWith("timeGrid");
    const dotColor =
      arg.event?.borderColor ||
      arg.event?.backgroundColor ||
      arg.borderColor ||
      arg.backgroundColor;
    const dot =
      !isTimeGrid && dotColor ? (
        <div
          className="fc-daygrid-event-dot eventkoi-calendar-event-dot"
          style={{ borderColor: dotColor }}
        />
      ) : null;

    // Empty return from formatCalendarTimeRange is intentional (multi-day
    // middle/end segment, Google style). Don't fall through to FC's
    // default which would resurrect the hidden time.
    const timeText =
      arg.event?.allDay || !arg.event?.start ? "" : formatCalendarTimeRange(arg);
    const gridContent = arg.event?.extendedProps?.grid_content;
    const showTime = gridContent?.show_time !== false && timeText;

    const parts = (
      <>
        {gridContent?.show_dot !== false ? dot : null}
        {showTime ? <span className="fc-event-time eventkoi-calendar-event-time">{isTimeGrid ? timeText : breakBeforeMeridiem(timeText)}</span> : null}
        {showTime ? " " : null}
        {gridContent?.show_title !== false ? (
          <span dir="auto" className="fc-event-title eventkoi-calendar-event-title">{title}</span>
        ) : null}
      </>
    );

    if (!gridContent?.before && !gridContent?.after) {
      return parts;
    }

    return (
      <div className="eventkoi-grid-event">
        {gridContent.before ? (
          <div
            className="eventkoi-grid-event__before"
            dangerouslySetInnerHTML={{ __html: gridContent.before }}
          />
        ) : null}
        <div className="eventkoi-grid-event__main">{parts}</div>
        {gridContent.after ? (
          <div
            className="eventkoi-grid-event__after"
            dangerouslySetInnerHTML={{ __html: gridContent.after }}
          />
        ) : null}
      </div>
    );
  };
  const formatInCalendarTz = (date, options) => {
    const opts = calendarTimeZone
      ? { ...options, timeZone: calendarTimeZone }
      : options;

    try {
      return new Intl.DateTimeFormat(localeToUse, opts).format(date);
    } catch {
      return new Intl.DateTimeFormat(localeToUse, options).format(date);
    }
  };

  const eventTimeFormat =
    timeFormat === "24"
      ? {
          hour: "2-digit",
          minute: "2-digit",
          hour12: false,
        }
      : {
          hour: "numeric",
          minute: "2-digit",
          hour12: true,
          // Keep the am/pm suffix in every locale: without it, non-English
          // sites rendered a bare hour ("10"), which reads as a count.
          omitZeroMinute: true,
          meridiem: "short",
        };

  const formatSlotLabel = (date) => {
    if (timeFormat === "24") {
      return formatInCalendarTz(date, {
        hour: "2-digit",
        minute: "2-digit",
        hour12: false,
      });
    }

    const formatted = formatInCalendarTz(date, {
      hour: "numeric",
      minute: "2-digit",
      hour12: true,
    });
    const withoutZeroMinutes = formatted.replace(/:00\b/, "");

    // Normalize or restore the am/pm suffix for every locale so a bare hour
    // is never shown (a French "10" is indistinguishable from a count).
    if (/([ap])\.?m?\.?$/i.test(withoutZeroMinutes)) {
      return withoutZeroMinutes.replace(/\s?([ap])\.?m?\.?$/i, (match, part) => {
        return ` ${getHourMeridiem(part.toLowerCase() === "a" ? 0 : 12)}`;
      });
    }

    // Greek, Korean, Japanese, Arabic and others write their own word for it.
    if (hasDayPeriod(localeToUse, date)) {
      return withoutZeroMinutes;
    }

    const numeric = withoutZeroMinutes.match(/\d{1,2}/);
    if (!numeric) {
      return withoutZeroMinutes;
    }

    const hour24 = parseInt(
      formatInCalendarTz(date, { hour: "numeric", hour12: false }),
      10
    );
    if (Number.isNaN(hour24)) {
      return withoutZeroMinutes;
    }

    return `${withoutZeroMinutes} ${getHourMeridiem(hour24)}`;
  };

  const normalizeTimeValue = (value) => {
    if (!value) return null;
    if (/^\d{2}:\d{2}:\d{2}$/.test(value)) {
      return value;
    }
    if (/^\d{2}:\d{2}$/.test(value)) {
      return `${value}:00`;
    }
    return null;
  };

  const globalDayStart = window.eventkoi_params?.day_start_time || "00:00";
  const dayStartTime = calendar?.day_start_time || globalDayStart;
  const scrollTime = normalizeTimeValue(dayStartTime) || "07:00:00";
  const slotMinTime = "00:00:00";
  const slotMaxTime = "24:00:00";
  const isTimeGridView =
    typeof view === "string" && view.startsWith("timeGrid");
  const startHour = parseInt(scrollTime.slice(0, 2), 10);
  const endHour = 23; // 11pm
  const visibleHours = Number.isFinite(startHour)
    ? Math.max(1, endHour - startHour + 1)
    : 17; // fallback 7 AM → 11 PM
  const slotMinutes = 30;
  const slotHeightMap = {
    1: 23.9,
    2: 24.1,
    3: 24.2,
    4: 24.4,
    5: 24.6,
    6: 24.8,
    7: 25.0,
    8: 25.2,
    9: 25.5,
    10: 25.8,
    11: 26.2,
    12: 26.6,
    13: 27.2,
    14: 27.8,
    15: 28.6,
    16: 29.4,
    17: 30.7,
    18: 32.4,
    19: 34.6,
    20: 38,
    21: 43,
    22: 54,
    23: 89,
  };
  const slotHeightPx =
    Number.isFinite(startHour) && slotHeightMap[startHour]
      ? slotHeightMap[startHour]
      : 25;
  const slotsToShow = visibleHours * (60 / slotMinutes); // 28 for 9am
  const useDefaultTimeGrid =
    !Number.isFinite(startHour) || startHour === 0;
  const timeGridHeight = useDefaultTimeGrid
    ? "auto"
    : slotsToShow * slotHeightPx;
  const [fittedHeight, setFittedHeight] = useState(null);
  const gridHeight =
    useDefaultTimeGrid || !fittedHeight
      ? timeGridHeight
      : Math.min(timeGridHeight, fittedHeight);

  const showStartHour = () => {
    const api = calendarRef?.current?.getApi?.();
    if (!api) {
      return;
    }
    const height = heightEndingAtMidnight(api.el, scrollTime);
    if (height) {
      setFittedHeight(height);
    }
    api.scrollToTime?.(scrollTime);
    measureScrollLane(api.el);
  };

  // A new height leaves the hours where they were, so line them up again.
  useEffect(() => {
    if (isTimeGridView && fittedHeight) {
      calendarRef?.current?.getApi?.()?.scrollToTime?.(scrollTime);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [gridHeight]);

  // FullCalendar turns scrollTime into a pixel offset using the slot height
  // it measures at that moment. A webfont arriving after mount makes every
  // slot a little taller, and the already-applied offset then points one
  // hour early (a start of 8 AM showed 7 AM). Re-anchor once the fonts are
  // in, unless the visitor has already scrolled the grid themselves.
  useEffect(() => {
    if (!isTimeGridView) {
      return undefined;
    }

    let cancelled = false;
    let userScrolled = false;

    const markUserScroll = () => {
      userScrolled = true;
    };
    window.addEventListener("wheel", markUserScroll, { passive: true });
    window.addEventListener("touchmove", markUserScroll, { passive: true });

    const reanchor = () => {
      if (cancelled || userScrolled) {
        return;
      }
      showStartHour();
    };

    document.fonts?.ready
      ?.then?.(() => setTimeout(reanchor, 0))
      ?.catch?.(() => {});
    // Belt for late non-font layout growth (slow stylesheets, zoom quirks).
    const lateTimer = setTimeout(reanchor, 1500);
    // Optimisation plugins (e.g. WP Rocket) can defer or delay the whole
    // bundle, so the grid settles well after any fixed timer; window load is a
    // second belt for that.
    window.addEventListener("load", reanchor);

    // The real trigger is the grid growing taller after the first scroll, which
    // late fonts, deferred stylesheets or a caching plugin can cause well after
    // any fixed timer. Watch the grid height and re-anchor when it changes, then
    // stop so it never fights the visitor's own scrolling.
    let observer;
    let stopObserverTimer;
    const observerStart = setTimeout(() => {
      const grid = calendarRef?.current
        ?.getApi?.()
        ?.el?.querySelector?.(".fc-timegrid-body");
      if (!grid || typeof ResizeObserver === "undefined") {
        return;
      }
      let lastHeight = grid.offsetHeight;
      observer = new ResizeObserver(() => {
        if (cancelled || userScrolled) {
          return;
        }
        const height = grid.offsetHeight;
        if (height !== lastHeight) {
          lastHeight = height;
          reanchor();
        }
      });
      observer.observe(grid);
      stopObserverTimer = setTimeout(() => observer?.disconnect(), 5000);
    }, 0);

    return () => {
      cancelled = true;
      clearTimeout(lateTimer);
      clearTimeout(observerStart);
      clearTimeout(stopObserverTimer);
      window.removeEventListener("wheel", markUserScroll);
      window.removeEventListener("touchmove", markUserScroll);
      window.removeEventListener("load", reanchor);
      observer?.disconnect();
    };
  }, [isTimeGridView, view, scrollTime, calendarRef]);

  // Publish the FullCalendar API upwards once it exists. The toolbar reads it
  // from a ref, and a ref assignment does not re-render, so without this the
  // toolbar holds `undefined` for the first render after every (re)mount and
  // its buttons silently do nothing.
  useEffect(() => {
    if (typeof onApiChange !== "function") {
      return undefined;
    }

    onApiChange(calendarRef?.current?.getApi?.() || null);

    return () => onApiChange(null);
  }, [onApiChange, calendarRef, isEmpty]);

  // `initialView` is only read when FullCalendar is constructed, so the React
  // `view` state is the single source of truth: whenever the two disagree
  // (a toggle click that landed before the API was published, or a late state
  // update), push the state onto the calendar.
  useEffect(() => {
    const api = calendarRef?.current?.getApi?.();
    if (!api || !view || api.view?.type === view) {
      return;
    }

    api.changeView(view);
  }, [calendarRef, view, isEmpty]);

  useEffect(() => {
    if (previousTimezoneRef.current === displayTimezoneKey) {
      return;
    }

    previousTimezoneRef.current = displayTimezoneKey;

    const api = calendarRef?.current?.getApi?.();
    const activeStart = api?.view?.activeStart;
    const activeEnd = api?.view?.activeEnd;
    const viewType = api?.view?.type || view || "";

    if (!activeStart || !activeEnd) {
      return;
    }

    const key = `${activeStart.toISOString()}_${activeEnd.toISOString()}_${viewType}_${displayTimezoneKey}`;
    const alreadyLoaded = lastRangeRef.current === key;

    setSelectedEvent(null);
    setAnchorPos(null);
    lastRangeRef.current = key;
    setCurrentDate(api.view?.currentStart || api.getDate?.());

    if (!alreadyLoaded) {
      loadEventsForView(activeStart, activeEnd, viewType);
    }

    if (viewType.startsWith("timeGrid")) {
      setTimeout(showStartHour, 0);
    }
  }, [
    calendarRef,
    displayTimezoneKey,
    lastRangeRef,
    loadEventsForView,
    scrollTime,
    setAnchorPos,
    setCurrentDate,
    setSelectedEvent,
    view,
  ]);

  if (isEmpty) {
    return (
      <div className="w-full">
        <div className="grid grid-cols-7 gap-2">
          {Array.from({ length: 35 }).map((_, i) => (
            <Skeleton key={i} className="h-24 w-full rounded-md" />
          ))}
        </div>
      </div>
    );
  }

  // Apply per-event calendar color
  const coloredEvents = Array.isArray(events)
    ? events.map((ev) => ({
        ...ev,
        url: getEventUrlWithTimezone(ev.url, timezone, calendarTimeZone),
        // White event text must stay readable, so a colour too light for it
        // is shown a little deeper.
        color: accessibleCalendarColor(ev.calendar_color),
        borderColor: accessibleCalendarColor(ev.calendar_color),
      }))
    : [];
  // Leave undefined when no concrete color is known so the server-printed
  // `:root` accent wins instead of being overridden by a hardcoded fallback.
  const calendarAccent = eventColor || calendar?.color || null;

  let start_day = days[startday || calendar?.startday || "sunday"];

  const openEventPopover = (eventEl, eventData, jsEvent) => {
    const rect = eventEl.getBoundingClientRect();
    const containerRect = gridWrapRef.current
      ?.querySelector(".fc")
      ?.getBoundingClientRect();
    if (!containerRect) return;

    const popoverWidth = 370;
    // Multi-day harnesses can span hundreds of pixels of column height, so
    // anchoring to rect.bottom drops the popover far below the click. Anchor
    // below the click point when we have it, capped to the harness bottom.
    // A click made with the keyboard has no pointer position (detail is 0).
    const clickY = jsEvent?.detail > 0 ? jsEvent.clientY : undefined;
    const anchorY =
      typeof clickY === "number"
        ? Math.min(clickY + 14, rect.bottom + 6)
        : rect.bottom + 6;
    const relY = anchorY - containerRect.top;

    let relX;
    if (rect.right - containerRect.left + popoverWidth > containerRect.width) {
      relX = rect.right - containerRect.left - popoverWidth;
    } else {
      relX = rect.left - containerRect.left;
    }

    if (window.innerWidth < 768) {
      setAnchorPos({ x: 0, y: relY });
    } else {
      setAnchorPos({ x: Math.max(0, relX), y: relY });
    }

    setSelectedEvent({
      ...eventData.extendedProps,
      title: eventData.title,
      start: eventData.startStr,
      end: eventData.endStr,
      allDay: eventData.allDay,
      url: eventData.url,
    });
  };
  const closeEventPopover = () => {
    setSelectedEvent(null);
    setAnchorPos(null);
  };

  return (
    <>
      <div
        ref={gridWrapRef}
        className={`eventkoi-calendar-grid relative${showLoading ? " ek-is-loading" : ""}`}
        aria-busy={showLoading}
        style={
          calendarAccent
            ? { "--ek-calendar-accent": accessibleCalendarColor(calendarAccent) }
            : undefined
        }
      >
      {showLoading && (
        <span role="status" className="sr-only">
            {__("Loading events…", "eventkoi-lite")}
          </span>
      )}
      <FullCalendar
        ref={calendarRef}
        locales={allLocales}
        locale={localeToUse}
        plugins={[dayGridPlugin, timeGridPlugin, listPlugin, luxonPlugin]}
        events={coloredEvents}
        timeZone={calendarTimeZone || "UTC"}
        initialView={view}
        initialDate={initialDate}
        weekends={true}
        firstDay={start_day}
        headerToolbar={false}
        slotEventOverlap={true}
        // FullCalendar tags a card fc-timegrid-event-short (our one-line
        // time+title layout) only when it is shorter than this, and its
        // default of 30px is below what the stacked layout needs: the
        // title's text ends 38.7px down. A 45-minute card lands at exactly
        // 30px, missed the cutoff, and spilled its title below the card.
        // 40px is the smallest threshold that covers the stacked layout
        // while leaving hour-long cards (41px) on two lines.
        eventShortHeight={40}
        nowIndicator={true}
        dayCellClassNames={(arg) => {
          // Tint days NOT in the user's configured working_days
          // (eventkoi_settings.working_days, Mon-first 0..6). Falls
          // back to Sat/Sun when the setting is unavailable.
          const wd = window.eventkoi_params?.working_days;
          const jsDay = arg.dow; // 0=Sun..6=Sat, in the calendar's timezone
          const monFirst = (jsDay + 6) % 7;
          const isWorking = Array.isArray(wd)
            ? wd.map((n) => Number(n)).includes(monFirst)
            : monFirst < 5;
          const names = ["eventkoi-calendar-day"];
          if (arg.isToday) names.push("eventkoi-calendar-day-today");
          if (arg.isOther) names.push("eventkoi-calendar-day-other");
          if (!isWorking) names.push("ek-non-working-day");
          return names;
        }}
        dayCellDidMount={(arg) => {
          // FullCalendar draws the day number itself, so its class is
          // added once the cell exists.
          arg.el
            .querySelector(".fc-daygrid-day-number")
            ?.classList.add("eventkoi-calendar-day-number");
        }}
        dayHeaderClassNames="eventkoi-calendar-day-header"
        eventClassNames="eventkoi-calendar-event"
        moreLinkClassNames="eventkoi-calendar-more"
        moreLinkContent={(arg) => (
          // A phone-width month cell is too narrow for "+2 more", so the
          // short "+2" is shown there instead (fullcalendar.scss).
          <>
            <span className="eventkoi-calendar-more-long">{arg.text}</span>
            <span className="eventkoi-calendar-more-short">
              {arg.shortText}
            </span>
          </>
        )}
        slotLabelClassNames="eventkoi-calendar-slot-label"
        eventsSet={() => scheduleCascade()}
        windowResize={() => scheduleCascade()}
        contentHeight={isTimeGridView ? gridHeight : "auto"}
        expandRows={!isTimeGridView}
        height={isTimeGridView ? gridHeight : "auto"}
        slotMinTime={slotMinTime}
        slotMaxTime={slotMaxTime}
        scrollTime={scrollTime}
        eventTimeFormat={eventTimeFormat}
        eventContent={renderEventContent}
        slotLabelContent={(args) => {
          const label = formatSlotLabel(args.date);
          return label ? <span>{label}</span> : null;
        }}
        dayHeaderContent={(args) => {
          const { date, view } = args;
          const headerTz = view?.calendar?.getOption("timeZone") || "UTC";
          const formatHeaderDate = (value, options) => {
            if (view?.type?.startsWith("timeGrid") && view?.calendar?.formatDate) {
              return view.calendar.formatDate(value, {
                ...options,
                locale: localeToUse,
              });
            }

            return formatDate(value, {
              ...options,
              locale: localeToUse,
              timeZone: headerTz,
            });
          };

          const dayName = formatHeaderDate(date, {
            weekday: compactHeaders ? "narrow" : "short",
          });

          // For week/day views → two lines: weekday + bold number
          if (view.type.startsWith("timeGrid")) {
            const fullDayNum = formatHeaderDate(date, {
              day: "numeric",
            });
            // "21日" takes two lines in a phone's narrow day, the number is enough.
            const dayNum = compactHeaders
              ? fullDayNum.replace(/[日일]$/, "")
              : fullDayNum;
            const dayKey = formatHeaderDate(date, {
              year: "numeric",
              month: "2-digit",
              day: "2-digit",
            });
            const todayKey = formatHeaderDate(new Date(), {
              year: "numeric",
              month: "2-digit",
              day: "2-digit",
            });
            const isToday = dayKey === todayKey;
            return (
              <div className="flex flex-col items-center leading-tight">
                <span className={isToday ? "font-semibold" : undefined}>
                  {dayName}
                </span>
                <span
                  className={
                    isToday
                      ? "eventkoi-calendar-day-number mt-0.5 inline-flex min-h-[32px] min-w-[32px] items-center justify-center rounded-full bg-muted px-2 text-base font-semibold"
                      : "eventkoi-calendar-day-number mt-0.5 inline-flex min-h-[32px] min-w-[32px] items-center justify-center rounded-full bg-transparent px-2 text-base font-semibold"
                  }
                >
                  {dayNum}
                </span>
              </div>
            );
          }

          // For month or list views → just the weekday name
          return <span>{dayName}</span>;
        }}
        viewDidMount={({ el }) => {
          setTimeout(() => nameTimeAxisHeader(el), 0);
        }}
        datesSet={({ start, end, view }) => {
          setTimeout(() => nameTimeAxisHeader(gridWrapRef.current), 0);
          const key = `${start.toISOString()}_${end.toISOString()}_${
            view?.type || ""
          }_${displayTimezoneKey}`;
          if (lastRangeRef.current === key) return;
          closeEventPopover();
          lastRangeRef.current = key;
          const anchorDate =
            calendarRef?.current?.getApi?.()?.getDate?.() ||
            view.currentStart ||
            start;
          loadEventsForView(start, end, view.type, anchorDate);
          setCurrentDate(anchorDate);
          if (view.type.startsWith("timeGrid")) {
            setTimeout(showStartHour, 0);
          }
        }}
        eventClick={(info) => {
          info.jsEvent.preventDefault();
          info.jsEvent.stopPropagation();
          // Safari does not focus a link on click. The popover returns focus
          // to whatever is focused when it opens, so make that this event.
          info.el.focus?.({ preventScroll: true });
          openEventPopover(info.el, info.event, info.jsEvent);
        }}
        eventDidMount={(info) => {
          // No aria-label here: the visible time and title are the name a
          // screen reader should read.
          if (info.view?.type?.startsWith("timeGrid")) {
            scheduleCascade();
          }
        }}
      />
      </div>

      {selectedEvent && anchorPos && (
        <EventPopover
          event={selectedEvent}
          container={gridWrapRef.current?.querySelector(".fc")}
          anchor={anchorPos}
          onClose={closeEventPopover}
          ignoreNextOutsideClick={ignoreNextOutsideClick}
          timezone={timezone}
          timeFormat={timeFormat}
          descriptionSource={descriptionSource}
        />
      )}
    </>
  );
}
