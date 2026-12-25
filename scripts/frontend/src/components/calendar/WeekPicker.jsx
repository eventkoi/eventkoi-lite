import { endOfWeek, getDaysInMonth, startOfWeek } from "date-fns";
import { useEffect, useState } from "react";
import { Calendar } from "../ui/calendar";
import {
  fromPickerDate,
  getCalendarZone,
  toPickerDate,
} from "@/lib/calendar-zone";
import { toLocaleTag } from "@/lib/locale-tag";

const dayLabels = {
  0: "sunday",
  1: "monday",
  2: "tuesday",
  3: "wednesday",
  4: "thursday",
  5: "friday",
  6: "saturday",
};

function getWeekStartDayByName(data, value) {
  const entry = Object.entries(data).find(([_, v]) => v === value);
  return entry ? Number(entry[0]) : undefined;
}

const wpLocale =
  typeof window !== "undefined" && window.eventkoi_params?.locale
    ? toLocaleTag(window.eventkoi_params.locale)
    : "en";

const weekPickerFormatters = {
  formatCaption: (date) =>
    new Intl.DateTimeFormat(wpLocale, {
      month: "long",
      year: "numeric",
    }).format(date),
  formatWeekdayName: (date) =>
    new Intl.DateTimeFormat(wpLocale, {
      weekday: "short",
    }).format(date),
};

export function WeekPicker({ calendarApi, currentDate, setCurrentDate }) {
  const { startday } = window.eventkoi_params;
  // This calendar's own first day, which can differ from the site's.
  const weekStartsOn =
    calendarApi?.getOption?.("firstDay") ??
    getWeekStartDayByName(dayLabels, startday);
  const zone = getCalendarZone(calendarApi);

  const [selectedDate, setSelectedDate] = useState(() =>
    toPickerDate(currentDate || new Date(), zone)
  );
  const [displayMonth, setDisplayMonth] = useState(selectedDate);

  useEffect(() => {
    if (currentDate) {
      const parsed = toPickerDate(currentDate, zone);
      setSelectedDate(parsed);
      setDisplayMonth(parsed);
    }
  }, [currentDate, zone]);

  const weekStart = startOfWeek(selectedDate, { weekStartsOn });
  const weekEnd = endOfWeek(selectedDate, { weekStartsOn });
  const selectedDays = { from: weekStart, to: weekEnd };

  const handleDateSelect = (date) => {
    if (!date) return;
    if (date.getTime() === selectedDate.getTime()) return;

    setSelectedDate(date);
    setDisplayMonth(date);

    const target = fromPickerDate(date, zone);
    if (calendarApi) {
      calendarApi.gotoDate(target);
    }
    if (setCurrentDate) {
      setCurrentDate(target);
    }
  };

  const handleMonthChange = (newMonth) => {
    // Keep same day number if possible
    const newSelected = new Date(
      newMonth.getFullYear(),
      newMonth.getMonth(),
      Math.min(selectedDate.getDate(), getDaysInMonth(newMonth))
    );

    // Update both month & selected date
    setDisplayMonth(newMonth);
    setSelectedDate(newSelected);

    const target = fromPickerDate(newSelected, zone);
    if (calendarApi) {
      calendarApi.gotoDate(target);
    }
    if (setCurrentDate) {
      setCurrentDate(target);
    }
  };

  return (
    <Calendar
      mode="single"
      selected={selectedDays}
      month={displayMonth}
      weekStartsOn={weekStartsOn}
      formatters={weekPickerFormatters}
      onSelect={handleDateSelect}
      onMonthChange={handleMonthChange}
      classNames={{
        day_range_end: "",
        day_range_middle: "",
        day_today: "",
        day_outside: "text-muted-foreground",
        day_disabled: "",
        row: "flex w-full mt-2 justify-between [&>*]:flex-1 [&>td:first-child>button]:rounded-l-md [&>td:last-child>button]:rounded-r-md",
        head_cell:
          "text-muted-foreground w-9 font-bold text-sm transition-colors",
        day_selected: "!bg-accent !text-black",
        cell: "h-9 w-9 p-0",
        day: "h-9 w-full border-0 [&:not([aria-selected='true'])]:bg-white hover:[&:not([aria-selected='true'])]:bg-accent [&:not([aria-selected='true'])]:rounded-md transition-colors",
        button: "cursor-pointer",
        nav_button:
          "bg-white border-0 h-8 w-10 hover:bg-accent rounded-md transition-colors",
        nav_icon: "w-2.5 h-2.5",
      }}
    />
  );
}
