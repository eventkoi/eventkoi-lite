/**
 * The end after the start moved: the event keeps its length. One hour when
 * there is no usable end yet.
 *
 * @param {import("luxon").DateTime|null} previousStart Start before the change.
 * @param {import("luxon").DateTime|null} previousEnd   End before the change.
 * @param {import("luxon").DateTime}      newStart      Start after the change.
 * @return {import("luxon").DateTime} The new end.
 */
export const getEndAfterStartChange = (previousStart, previousEnd, newStart) => {
  if (
    !previousStart?.isValid ||
    !previousEnd?.isValid ||
    previousEnd <= previousStart
  ) {
    return newStart.plus({ hours: 1 });
  }

  return newStart.plus(previousEnd.diff(previousStart));
};

/**
 * The listed days of a date range with both of its ends set. The first day
 * holds the start and the last day holds the end.
 *
 * @param {Array}  days     Listed days.
 * @param {string} startIso Start in UTC.
 * @param {string} endIso   End in UTC.
 * @return {Array} New list of days.
 */
export const withRangeDates = (days, startIso, endIso) => {
  const rows =
    Array.isArray(days) && days.length ? [...days] : [{ all_day: false }];
  const last = rows.length - 1;

  rows[0] = { ...rows[0], start_date: startIso };
  rows[last] = { ...rows[last], end_date: endIso };

  return rows;
};
