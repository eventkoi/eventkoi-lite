import { __ } from "@wordpress/i18n";
import { useOutletContext } from "react-router-dom";


import { Box } from "@/components/box";
import { CalendarDisplay } from "@/components/calendar/calendar-display";
import { CalendarDayStartTime } from "@/components/calendar/calendar-day-start-time";
import { CalendarStartDay } from "@/components/calendar/calendar-start-day";
import { CalendarTimeFrame } from "@/components/calendar/calendar-time-frame";
import { Heading } from "@/components/heading";
import { Panel } from "@/components/panel";

export function CalendarEditDetails() {
  const [calendar, setCalendar] = useOutletContext();

  return (
    <Box>
      <div className="grid w-full">
        <Panel variant="header" className="gap-1">
          <Heading level={3}>{__("Additional details", "eventkoi-lite")}</Heading>
        </Panel>
        <div className="flex flex-col px-6 pb-8 pt-2 w-full gap-8">
          <CalendarDisplay calendar={calendar} setCalendar={setCalendar} />
          <CalendarTimeFrame calendar={calendar} setCalendar={setCalendar} />
          <CalendarDayStartTime calendar={calendar} setCalendar={setCalendar} />
          <CalendarStartDay calendar={calendar} setCalendar={setCalendar} />
        </div>
      </div>
    </Box>
  );
}
