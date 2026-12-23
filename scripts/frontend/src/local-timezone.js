import { DateTime } from "luxon";
import {
  formatTimezoneLabel,
  normalizeTimeZone,
  toWpDate,
  wpToLuxonFormat,
} from "@/lib/date-utils";
import { toLocaleTag } from "@/lib/locale-tag";
import { localizeMeridiem } from "@/lib/meridiem";

const shouldAutoDetect =
  typeof window !== "undefined" &&
  !!window.eventkoi_params?.auto_detect_timezone &&
  window.eventkoi_params.auto_detect_timezone !== "0";

const is24h =
  typeof window !== "undefined" &&
  window.eventkoi_params?.time_format === "24";

const dateFmt =
  typeof window !== "undefined"
    ? wpToLuxonFormat(window.eventkoi_params?.date_format || "F j, Y")
    : "LLLL d, yyyy";

const wpTimeFormatRaw =
  typeof window !== "undefined"
    ? window.eventkoi_params?.time_format_string || "g:i a"
    : "g:i a";
const wpTimeFormat = wpToLuxonFormat(wpTimeFormatRaw);

const localeToUse =
  typeof window !== "undefined" && window.eventkoi_params?.locale
    ? toLocaleTag(window.eventkoi_params.locale)
    : "en";

function applyMeridiemCasing(value) {
  return localizeMeridiem(value, wpTimeFormatRaw);
}

function getPageEventZone() {
  // A single event page carries its own timezone (which may be a per-event
  // override) on the label and datetime nodes. Prefer it over the site
  // timezone so overridden events display in their own zone by default.
  if (typeof document === "undefined") {
    return null;
  }

  const node =
    document.querySelector(".ek-timezone[data-source-tz]") ||
    document.querySelector(".ek-datetime[data-tz]");

  return (
    node?.getAttribute("data-source-tz") || node?.getAttribute("data-tz") || null
  );
}

function getSourceZone(tz) {
  return (
    tz ||
    getPageEventZone() ||
    window.eventkoi_params?.timezone_string ||
    window.eventkoi_params?.timezone_override ||
    window.eventkoi_params?.timezone ||
    "UTC"
  );
}

function getBrowserZone() {
  return (
    DateTime.local().zoneName ||
    Intl.DateTimeFormat().resolvedOptions().timeZone ||
    "UTC"
  );
}

function getRequestedDisplayZone() {
  const params = new URLSearchParams(window.location.search);
  const requested = params.get("tz");
  const browserZone = getBrowserZone();

  if (!requested) {
    return null;
  }

  if (requested === "local") {
    return browserZone;
  }

  const normalized = normalizeTimeZone(requested);
  return DateTime.now().setZone(normalized).isValid ? normalized : null;
}

function getDisplayZone() {
  return getRequestedDisplayZone() || getBrowserZone();
}

function formatDisplayZoneLabel(zone) {
  const raw = String(zone || "").trim();
  const utcOffsetMatch = raw.match(/^UTC([+-])(\d{1,2})(?::?(\d{2}))?$/i);

  if (utcOffsetMatch) {
    const sign = utcOffsetMatch[1];
    const hours = parseInt(utcOffsetMatch[2], 10);
    const minutes = utcOffsetMatch[3] || "00";
    return minutes === "00" ? `UTC${sign}${hours}` : `UTC${sign}${hours}:${minutes}`;
  }

  if (/^(Etc\/GMT|[+-]\d{1,2}(?::?\d{2})?$)/i.test(raw)) {
    return formatTimezoneLabel(raw, is24h ? "24" : "12", false);
  }

  return raw;
}

function hasDisplayZoneOverride() {
  if (typeof window === "undefined") {
    return false;
  }

  return getRequestedDisplayZone() !== null;
}

function parseWithZone(iso, tz) {
  if (!iso) return null;

  const hasOffset = /[+-]\d\d:\d\d|Z$/i.test(iso);
  if (hasOffset) {
    const dt = DateTime.fromISO(iso, { setZone: true });
    return dt.isValid ? dt : DateTime.fromISO(iso);
  }

  const dt = DateTime.fromISO(iso, { zone: tz || "UTC" });
  return dt.isValid ? dt : DateTime.fromISO(iso);
}

// Older Safari rejects offset zones such as "-08:00", which left all-day
// dates blank. Luxon's own fixed-offset form ("UTC-8") needs no browser
// support, so it is used only when the browser refuses the zone.
function toLuxonZone(tz) {
  if (!tz || DateTime.now().setZone(tz).isValid) {
    return tz;
  }

  const match = String(tz)
    .trim()
    .match(/^(?:UTC)?([+-])(\d{1,2})(?::?(\d{2}))?$/i);
  if (!match) {
    return tz;
  }

  const minutes = match[3] && match[3] !== "00" ? `:${match[3]}` : "";
  return `UTC${match[1]}${Number(match[2])}${minutes}`;
}

function parseAllDayDate(date, tz) {
  if (!date) return null;
  const dt = DateTime.fromISO(date, { zone: tz || "UTC" }).setLocale(localeToUse);
  return dt.isValid ? dt : null;
}

function formatRange(
  startISO,
  endISO,
  tz,
  isAllDay,
  allDayStartDate = "",
  allDayEndDate = "",
  allDayTz = ""
) {
  const localZone = getDisplayZone();
  const sourceZone = getSourceZone(tz);
  const start = parseWithZone(startISO, sourceZone);
  if (!start?.isValid) return null;

  if (isAllDay) {
    const allDayZone = toLuxonZone(getSourceZone(allDayTz || sourceZone));
    const startLocal =
      parseAllDayDate(allDayStartDate, allDayZone) ||
      start.setZone(allDayZone).setLocale(localeToUse);

    if (!endISO) {
      return toWpDate(startLocal, dateFmt);
    }

    const end = parseWithZone(endISO, sourceZone);
    if (!end?.isValid) {
      return toWpDate(startLocal, dateFmt);
    }

    const hasExplicitAllDayEndDate = !!allDayEndDate;
    let endLocal =
      parseAllDayDate(allDayEndDate, allDayZone) ||
      end.setZone(allDayZone).setLocale(localeToUse);
    const durationMs = end.toMillis() - start.toMillis();
    if (durationMs > 0 && durationMs <= 24 * 60 * 60 * 1000) {
      return toWpDate(startLocal, dateFmt);
    }

    if (
      !hasExplicitAllDayEndDate &&
      !endLocal.hasSame(startLocal, "day") &&
      endLocal.hour === 0 &&
      endLocal.minute === 0 &&
      endLocal.second === 0 &&
      endLocal.millisecond === 0
    ) {
      endLocal = endLocal.minus({ days: 1 });
    }

    if (endLocal <= startLocal || endLocal.hasSame(startLocal, "day")) {
      return toWpDate(startLocal, dateFmt);
    }

    return `${toWpDate(startLocal, dateFmt)} — ${toWpDate(endLocal, dateFmt)}`;
  }

  const startLocal = start.setZone(localZone).setLocale(localeToUse);
  const timeFmt = wpTimeFormat || (is24h ? "HH:mm" : "h:mm a");
  let output = applyMeridiemCasing(toWpDate(startLocal, dateFmt + ", " + timeFmt));
  if (endISO) {
    const end = parseWithZone(endISO, sourceZone);
    if (end?.isValid) {
      const endLocal = end.setZone(localZone).setLocale(localeToUse);
      const sameDay = startLocal.toISODate() === endLocal.toISODate();
      output +=
        " — " +
        applyMeridiemCasing(
          toWpDate(endLocal, sameDay ? timeFmt : dateFmt + ", " + timeFmt)
        );
    }
  }
  return output;
}

// A multi-day event shown as its dates, then its start and end time.
function formatDailyRange(startISO, endISO, tz) {
  const localZone = getDisplayZone();
  const sourceZone = getSourceZone(tz);
  const start = parseWithZone(startISO, sourceZone);
  const end = parseWithZone(endISO, sourceZone);
  if (!start?.isValid || !end?.isValid) return null;

  const startLocal = start.setZone(localZone).setLocale(localeToUse);
  const endLocal = end.setZone(localZone).setLocale(localeToUse);
  if (startLocal.toISODate() === endLocal.toISODate()) return null;

  const timeFmt = wpTimeFormat || (is24h ? "HH:mm" : "h:mm a");
  const startTime = applyMeridiemCasing(startLocal.toFormat(timeFmt));
  const endTime = applyMeridiemCasing(endLocal.toFormat(timeFmt));
  const times = startTime === endTime ? startTime : `${startTime} — ${endTime}`;

  return `${toWpDate(startLocal, dateFmt)} — ${toWpDate(endLocal, dateFmt)}, ${times}`;
}

// Single pieces of a date (its time, its month) carry their own format.
function rewriteDateParts() {
  const zone = getDisplayZone();

  document.querySelectorAll(".ek-datetime-part").forEach((node) => {
    const format = node.getAttribute("data-ek-format");
    const [start, end] = ["data-start", "data-end"].map((name) => {
      const dt = parseWithZone(node.getAttribute(name), "UTC");
      return dt?.isValid ? dt.setZone(zone).setLocale(localeToUse) : null;
    });
    if (!format || !start) return;

    const write = (dt) => localizeMeridiem(toWpDate(dt, wpToLuxonFormat(format)), format);
    const text = write(start);
    const endText = end ? write(end) : text;
    node.textContent = endText === text ? text : `${text} — ${endText}`;
  });
}

function rewriteEventDates() {
  if (!shouldAutoDetect && !hasDisplayZoneOverride()) return;
  rewriteDateParts();
  const nodes = document.querySelectorAll(".ek-datetime");

  nodes.forEach((node) => {
    let startISO = node.getAttribute("data-start");
    const endISO = node.getAttribute("data-end");
    const tz = getSourceZone(node.getAttribute("data-tz"));
    let isAllDay = node.getAttribute("data-all-day") === "1";
    const allDayStartDate = node.getAttribute("data-all-day-start-date") || "";
    const allDayEndDate = node.getAttribute("data-all-day-end-date") || "";
    const allDayTz = node.getAttribute("data-all-day-tz") || "";

    // Fallback: infer all-day from a full-day range (00:00:00 → 23:59:*)
    // when the HTML wrapper doesn't carry the flag (older templates).
    if (!isAllDay && startISO && endISO) {
      const s = parseWithZone(startISO, tz)?.setZone(tz);
      const e = parseWithZone(endISO, tz)?.setZone(tz);
      if (
        s?.isValid &&
        e?.isValid &&
        s.hour === 0 &&
        s.minute === 0 &&
        s.second === 0 &&
        e.hour === 23 &&
        e.minute >= 58
      ) {
        isAllDay = true;
      }
    }

    // Fallback: try to parse the text if data-start is missing.
    if (!startISO) {
      const text = node.textContent.trim();
      const datePart = text.split(/[–-]/)[0].trim();
      const formats = [
        "d LLLL yyyy, HH:mm",
        "d LLL yyyy, HH:mm",
        "dd LLL yyyy, HH:mm",
        "d LLLL yyyy, h:mm a",
        "d LLL yyyy, h:mm a",
        "dd LLL yyyy, h:mm a",
        "d LLLL yyyy",
        "d LLL yyyy",
        "dd LLL yyyy",
      ];

      for (const fmt of formats) {
        const dt = DateTime.fromFormat(datePart, fmt, {
          zone: tz,
          locale: localeToUse,
        });
        if (dt.isValid) {
          startISO = dt.toUTC().toISO();
          break;
        }
      }
    }

    if (!startISO) return;
    if (node.getAttribute("data-ek-daily") === "1" && endISO && !isAllDay) {
      const dailyText = formatDailyRange(startISO, endISO, tz);
      if (dailyText) {
        node.firstChild
          ? (node.firstChild.textContent = dailyText)
          : (node.textContent = dailyText);
        return;
      }
    }

    const text = formatRange(
      startISO,
      endISO,
      tz,
      isAllDay,
      allDayStartDate,
      allDayEndDate,
      allDayTz
    );
    if (text) {
      node.firstChild
        ? (node.firstChild.textContent = text)
        : (node.textContent = text);
    }
  });

  // Update timezone labels when present.
  const tzNodes = document.querySelectorAll(".ek-timezone");
  const localZone = getDisplayZone();
  tzNodes.forEach((node) => {
    node.textContent = formatDisplayZoneLabel(localZone);
  });
}

// Rows added later (load more, infinite scroll, paging without a reload) come
// from the server in the site's time, so they get the visitor's time as well.
function watchForNewDates() {
  if (!shouldAutoDetect && !hasDisplayZoneOverride()) return;

  const selector = ".ek-datetime, .ek-datetime-part, .ek-timezone";
  let queued = false;

  new MutationObserver((mutations) => {
    const hasNewDates = mutations.some(
      (mutation) =>
        mutation.type === "attributes" ||
        Array.from(mutation.addedNodes).some(
          (node) =>
            node.nodeType === 1 &&
            (node.matches(selector) || node.querySelector(selector))
        )
    );
    if (!hasNewDates || queued) return;

    queued = true;
    window.requestAnimationFrame(() => {
      queued = false;
      rewriteEventDates();
    });
  }).observe(document.body, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ["data-start", "data-end"],
  });
}

document.addEventListener("DOMContentLoaded", () => {
  rewriteEventDates();
  watchForNewDates();
});
