import { DateTime } from "luxon";

/**
 * The calendar shows its days in its own timezone: the site's by default, or
 * the one the visitor picked. A plain Date is read with the visitor's clock,
 * which can be a different day, so day, week and month maths go through here.
 */

/**
 * The timezone the calendar is showing.
 */
export function getCalendarZone(calendarApi, timezone) {
  const zone =
    calendarApi?.getOption?.("timeZone") ||
    timezone ||
    window.eventkoi_params?.timezone ||
    "UTC";

  if (zone === "local") {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";
  }

  return DateTime.now().setZone(zone).isValid ? zone : "UTC";
}

/**
 * The calendar's day for a moment, as a local Date a date picker can show.
 */
export function toPickerDate(value, zone) {
  const moment =
    value instanceof Date
      ? DateTime.fromJSDate(value, { zone })
      : DateTime.fromISO(String(value ?? ""), { zone });
  const day = moment.isValid ? moment : DateTime.now().setZone(zone);

  return new Date(day.year, day.month - 1, day.day);
}

/**
 * The moment a day chosen in a date picker starts in the calendar.
 */
export function fromPickerDate(date, zone) {
  return DateTime.fromObject(
    { year: date.getFullYear(), month: date.getMonth() + 1, day: date.getDate() },
    { zone }
  ).toJSDate();
}

/**
 * The open date as a Date. Until someone navigates it is a plain day, such as
 * "2026-12-01".
 */
export function toCalendarDate(value, zone) {
  if (value instanceof Date) return value;
  const day = DateTime.fromISO(String(value || ""), { zone });
  return day.isValid ? day.toJSDate() : null;
}

/**
 * Whether two moments fall in the same month of the calendar.
 */
export function isSameCalendarMonth(a, b, zone) {
  return DateTime.fromJSDate(a, { zone }).hasSame(
    DateTime.fromJSDate(b, { zone }),
    "month"
  );
}
