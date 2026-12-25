import { __ } from "@wordpress/i18n";
import { ensureUtcZ } from "./date-utils";

/**
 * Whether an end comes before its start. Missing dates are not an error.
 *
 * @param {string|Date|null} start Start, stored in UTC.
 * @param {string|Date|null} end   End, stored in UTC.
 * @return {boolean}
 */
export function endsBeforeStart(start, end) {
  if (!start || !end) {
    return false;
  }

  const [from, to] = [start, end].map((value) =>
    (value instanceof Date ? value : new Date(ensureUtcZ(value))).getTime()
  );

  return to < from;
}

/**
 * The date mistake that has to be fixed before an event can be saved.
 *
 * @param {Object} event Event being edited.
 * @return {string} Message, or an empty string when the dates are fine.
 */
export function getEventDateError(event) {
  const isStandard = event?.date_type !== "recurring";
  const pairs =
    event?.standard_type === "continuous"
      ? [event]
      : event?.event_days || [];

  if (
    !event?.tbc &&
    isStandard &&
    pairs.some((item) => endsBeforeStart(item?.start_date, item?.end_date))
  ) {
    return __("End date cannot be before the start date.", "eventkoi-lite");
  }

  if (
    event?.attendance_mode === "rsvp" &&
    endsBeforeStart(event?.rsvp_sale_start, event?.rsvp_sale_end)
  ) {
    return __("RSVP closing date cannot be before the opening date.", "eventkoi-lite");
  }

  return "";
}

/**
 * The same check for one date of a recurring event.
 *
 * @param {Object} data      Changes made to this date.
 * @param {number} timestamp Its place in the series, in seconds.
 * @return {string} Message, or an empty string when the dates are fine.
 */
export function getInstanceDateError(data, timestamp) {
  const start =
    data?.start_date_override || new Date(Number(timestamp) * 1000);

  if (endsBeforeStart(start, data?.end_date_override)) {
    return __("End date cannot be before the start date.", "eventkoi-lite");
  }

  if (
    endsBeforeStart(
      data?.rsvp_sale_start_override,
      data?.rsvp_sale_end_override
    )
  ) {
    return __("RSVP closing date cannot be before the opening date.", "eventkoi-lite");
  }

  return "";
}
