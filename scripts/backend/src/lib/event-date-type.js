import { DateTime } from "luxon";
import { ensureUtcZ, normalizeTimeZone } from "./date-utils";

const EMPTY_DAY = { start_date: null, end_date: null, all_day: false };

const toUtcIso = (date) => date.toUTC().toISO({ suppressMilliseconds: true });

const millis = (value) => {
  const parsed = value ? Date.parse(ensureUtcZ(value)) : NaN;

  return Number.isNaN(parsed) ? Number.POSITIVE_INFINITY : parsed;
};

/**
 * A date range as one listed day: the first day, with the same times.
 */
const rangeToDay = (event, fallbackTz) => {
  const source = event?.event_days?.[0] || {};
  const allDay = !!source.all_day;

  if (!event?.start_date) {
    return { ...EMPTY_DAY, all_day: allDay };
  }

  const zone = normalizeTimeZone(
    (allDay && (source.all_day_timezone || event.all_day_timezone)) ||
      event.timezone ||
      fallbackTz ||
      "UTC"
  );
  const start = DateTime.fromISO(ensureUtcZ(event.start_date), { zone });

  if (!start.isValid) {
    return { ...EMPTY_DAY, all_day: allDay };
  }

  if (allDay) {
    const written = DateTime.fromISO(String(source.all_day_start_date || ""), {
      zone,
    });
    const first = (written.isValid ? written : start).startOf("day");

    return {
      all_day: true,
      start_date: toUtcIso(first),
      end_date: toUtcIso(first.set({ hour: 23, minute: 59, second: 59 })),
      all_day_timezone: zone,
      all_day_start_date: first.toISODate(),
      all_day_end_date: first.toISODate(),
      all_day_end_exclusive_date: first.plus({ days: 1 }).toISODate(),
    };
  }

  let end = event.end_date
    ? DateTime.fromISO(ensureUtcZ(event.end_date), { zone })
    : null;

  if (end?.isValid && end.diff(start, "hours").hours >= 24) {
    end = start.set({ hour: end.hour, minute: end.minute });
    if (end <= start) {
      end = end.plus({ days: 1 });
    }
  }

  return {
    all_day: false,
    start_date: toUtcIso(start),
    end_date: end?.isValid ? toUtcIso(end) : null,
  };
};

/**
 * The listed day that comes first, as a date range.
 */
const daysToRange = (event) => {
  const [first] = (event?.event_days || [])
    .filter((day) => day?.start_date)
    .sort((a, b) => millis(a.start_date) - millis(b.start_date));

  if (!first) {
    return { start_date: null, end_date: null, event_days: [] };
  }

  const { _uid, ...day } = first;

  return {
    start_date: day.start_date,
    end_date: day.end_date || null,
    event_days: [day],
  };
};

/**
 * Switch between "Single date range" and "Multiple times and dates" without
 * losing what was entered.
 *
 * Each type gets its own dates back when it was used earlier in this session.
 * Otherwise the first date and its times carry over.
 *
 * @param {Object} event      Event being edited.
 * @param {string} type       "continuous" or "selected".
 * @param {Object} remembered Dates per type, updated in place.
 * @param {string} fallbackTz Site timezone.
 * @return {Object} The event with its new type and dates.
 */
export function switchStandardType(event, type, remembered, fallbackTz) {
  const current = event?.standard_type === "selected" ? "selected" : "continuous";

  if (type === current || !["continuous", "selected"].includes(type)) {
    return event;
  }

  remembered[current] = {
    start_date: event.start_date ?? null,
    end_date: event.end_date ?? null,
    event_days: event.event_days ?? [],
  };

  const dates =
    remembered[type] ||
    (type === "selected"
      ? {
          start_date: null,
          end_date: null,
          event_days: [rangeToDay(event, fallbackTz)],
        }
      : daysToRange(event));

  return { ...event, ...dates, standard_type: type };
}
