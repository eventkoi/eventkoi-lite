const onClock = (dateTime) => dateTime.setZone("utc", { keepLocalTime: true });

/**
 * End of one date of a series. It ends at the same clock time as the first
 * date, also when the clocks change between its start and end.
 *
 * @param {DateTime} start      Start of the date.
 * @param {DateTime} firstStart Start of the first date, in the same zone.
 * @param {DateTime} firstEnd   End of the first date, in the same zone.
 * @return {DateTime} End of the date.
 */
export function getOccurrenceEnd(start, firstStart, firstEnd) {
  const end = onClock(start)
    .plus(onClock(firstEnd).diff(onClock(firstStart)))
    .setZone(start.zone, { keepLocalTime: true });

  return end < start ? start : end;
}
