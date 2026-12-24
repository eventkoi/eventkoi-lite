import { DateTime } from "luxon";
import { describe, expect, it } from "vitest";
import {
  getEndAfterStartChange,
  withRangeDates,
} from "../../scripts/backend/src/lib/event-range";

const zone = "America/New_York";
const at = (iso) => DateTime.fromISO(iso, { zone });
const end = (from, to, start) =>
  getEndAfterStartChange(from && at(from), to && at(to), at(start)).toFormat(
    "yyyy-MM-dd HH:mm"
  );

describe("getEndAfterStartChange", () => {
  it.each(["17:00", "16:00", "09:15", "23:59"])(
    "keeps a 9:00 to %s event as it is when the start did not change",
    (time) => {
      expect(
        end("2027-01-12T09:00", `2027-01-12T${time}`, "2027-01-12T09:00")
      ).toBe(`2027-01-12 ${time}`);
    }
  );

  it("keeps the length when the time or the date changes", () => {
    const from = ["2027-01-12T09:00", "2027-01-12T17:00"];
    expect(end(...from, "2027-01-12T10:00")).toBe("2027-01-12 18:00");
    expect(end(...from, "2027-01-14T09:00")).toBe("2027-01-14 17:00");
  });

  it.each(["2027-03-14", "2027-11-07"])(
    "keeps 9:00 to 17:00 on the day the clocks change (%s)",
    (day) => {
      expect(
        end("2027-01-12T09:00", "2027-01-12T17:00", `${day}T09:00`)
      ).toBe(`${day} 17:00`);
    }
  );

  it("keeps an event that ends the next day", () => {
    expect(
      end("2027-01-12T22:00", "2027-01-13T02:00", "2027-01-20T22:00")
    ).toBe("2027-01-21 02:00");
  });

  it("gives one hour when there is no usable end", () => {
    expect(end("2027-01-12T09:00", null, "2027-01-12T09:00")).toBe(
      "2027-01-12 10:00"
    );
    expect(
      end("2027-01-12T09:00", "2027-01-12T08:00", "2027-01-12T09:00")
    ).toBe("2027-01-12 10:00");
  });
});

describe("withRangeDates", () => {
  const start = "2027-01-14T14:00:00Z";
  const finish = "2027-01-14T21:00:00Z";

  it("replaces both dates of the day and keeps the rest", () => {
    const days = [{ _uid: "a", all_day: false, start_date: "old", end_date: "old" }];
    expect(withRangeDates(days, start, finish)).toEqual([
      { _uid: "a", all_day: false, start_date: start, end_date: finish },
    ]);
    expect(days[0].start_date).toBe("old");
  });

  it("adds the day when there is none", () => {
    const day = { all_day: false, start_date: start, end_date: finish };
    expect(withRangeDates([], start, finish)).toEqual([day]);
    expect(withRangeDates(undefined, start, finish)).toEqual([day]);
  });

  it("puts the start on the first day and the end on the last", () => {
    const days = [
      { start_date: "a", end_date: "b" },
      { start_date: "c", end_date: "d" },
    ];
    expect(withRangeDates(days, start, finish)).toEqual([
      { start_date: start, end_date: "b" },
      { start_date: "c", end_date: finish },
    ]);
  });
});
