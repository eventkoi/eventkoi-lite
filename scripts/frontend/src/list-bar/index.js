/**
 * Event bar for custom event lists.
 *
 * Mounts the calendar's own toolbar above a list the server rendered. The
 * list is not ours to redraw, so the month travels in the page
 * address and the page reloads; search opens the same results panel
 * the calendar uses.
 *
 * @package EventKoi
 */

import { createRoot } from "react-dom/client";
import { useEffect, useState } from "react";
import { DateTime } from "luxon";
import { _n, sprintf } from "@wordpress/i18n";

import ErrorBoundary from "@/components/ErrorBoundary";
import { CalendarToolbar } from "@/components/calendar/calendar-toolbar";
import { safeNormalizeTimeZone } from "@/lib/date-utils";
import publicApi from "@/lib/public-api";

const parseIds = (value) =>
  String(value || "")
    .split(",")
    .map((id) => Number(id))
    .filter((id) => id > 0);

const displayTimezone = () => {
  const requested = new URLSearchParams(window.location.search).get("tz");

  return safeNormalizeTimeZone(
    requested ||
      window.eventkoi_params?.timezone_override ||
      window.eventkoi_params?.timezone ||
      "UTC"
  );
};

// Every control lands on page one: a page number belongs to the result set
// it was counted in. Page builder loops keep their page number in their own
// address parts, so those are cleared too.
const PAGE_PARAMS = ["ek_page", "paged", "page"];
const PAGE_PARAM_PREFIXES = ["e-page-", "paged-", "loop-"];
const PAGE_PATH = /\/(?:page|paged-\d+)\/\d+\/?$/;

// Some loops page as /my-list/2/. The page's own pagination links say where
// page one lives, so only an address they point back to is trimmed.
const firstPagePath = () => {
  const here = window.location.pathname;

  for (const link of document.querySelectorAll("a.page-numbers")) {
    let path;

    try {
      path = new URL(link.href, window.location.href).pathname;
    } catch {
      continue;
    }

    if (
      path !== here &&
      here.startsWith(path) &&
      /^\d+\/?$/.test(here.slice(path.length))
    ) {
      return path;
    }
  }

  return null;
};

const goTo = (change) => {
  const url = new URL(window.location.href);

  change(url.searchParams);
  PAGE_PARAMS.forEach((name) => url.searchParams.delete(name));
  [...url.searchParams.keys()]
    .filter((name) => PAGE_PARAM_PREFIXES.some((prefix) => name.startsWith(prefix)))
    .forEach((name) => url.searchParams.delete(name));
  url.pathname = firstPagePath() || url.pathname.replace(PAGE_PATH, "/");
  window.location.assign(url.toString());
};

function ListBar({
  month,
  searchCalendars,
  total,
  feedUrl,
  feedWebcal,
}) {
  const timezone = displayTimezone();
  const zone = timezone === "local" ? undefined : timezone;
  const timeFormat = window.eventkoi_params?.time_format || "12";

  const picked = month ? DateTime.fromISO(`${month}-01`, { zone }) : null;
  const currentDate = picked?.isValid ? picked.toJSDate() : new Date();

  const [search, setSearch] = useState("");
  const [results, setResults] = useState([]);
  const [pending, setPending] = useState(false);
  const term = search.trim();

  useEffect(() => {
    if (!term) {
      setResults([]);
      setPending(false);
      return undefined;
    }

    setPending(true);
    let active = true;
    const handle = setTimeout(async () => {
      try {
        const params = new URLSearchParams({
          id: searchCalendars.join(","),
          display: "calendar",
          search: term,
          tz: timezone,
        });
        const res = await publicApi({
          path: `/calendar_events?${params.toString()}`,
          method: "get",
        });
        if (active) {
          setResults(Array.isArray(res?.events) ? res.events : []);
          setPending(false);
        }
      } catch {
        if (active) {
          setResults([]);
          setPending(false);
        }
      }
    }, 250);

    return () => {
      active = false;
      clearTimeout(handle);
    };
  }, [term, timezone, searchCalendars]);

  const showMonth = (date, { today = false } = {}) => {
    // Today goes back to the list as it opens, not to the first of the month.
    if (today) {
      goTo((params) => params.delete("ek_month"));
      return;
    }

    const next = DateTime.fromJSDate(date, { zone });

    if (!next.isValid) {
      return;
    }

    goTo((params) => params.set("ek_month", next.toFormat("yyyy-LL")));
  };

  // A bar standing on its own does not know how many events the list found.
  const hasCount = total !== null && total !== "";
  const count = Number(total) || 0;
  const countLabel = sprintf(
    /* translators: %s: number of events */
    _n("%s event", "%s events", count, "eventkoi-lite"),
    new Intl.NumberFormat().format(count)
  );

  return (
    <div className="relative">
      <CalendarToolbar
        calendar={{ id: searchCalendars[0] || 0 }}
        calendarApi={null}
        currentDate={currentDate}
        setCurrentDate={showMonth}
        view="month"
        setView={() => {}}
        display="list"
        setDisplay={() => {}}
        visibleViews={["list"]}
        events={results}
        globalSearch={true}
        searching={pending}
        timezone={timezone}
        timeFormat={timeFormat}
        search={search}
        setSearch={setSearch}
        feedUrl={feedUrl}
        feedWebcal={feedWebcal}
      />

      {hasCount && (
        <div className="flex items-center justify-between gap-3 py-4 text-sm">
          <span
            className="eventkoi-calendar-count text-muted-foreground"
            aria-live="polite"
          >
            {countLabel}
          </span>
        </div>
      )}
    </div>
  );
}

export function mountEventKoiListBars(rootElement = document) {
  rootElement.querySelectorAll(".eventkoi-list-bar").forEach((el) => {
    if (el.dataset.eventkoiMounted) {
      return;
    }

    createRoot(el).render(
      <ErrorBoundary>
        <ListBar
          month={el.getAttribute("data-month")}
          searchCalendars={parseIds(el.getAttribute("data-search-calendars"))}
          total={el.getAttribute("data-total")}
          feedUrl={el.getAttribute("data-feed-url")}
          feedWebcal={el.getAttribute("data-feed-webcal")}
        />
      </ErrorBoundary>
    );

    el.dataset.eventkoiMounted = "true";
  });
}

if (typeof window !== "undefined") {
  mountEventKoiListBars();
}
