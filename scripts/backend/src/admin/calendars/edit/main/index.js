import { Box } from "@/components/box";
import { CalendarColor } from "@/components/calendar/calendar-color";
import { CalendarDefaults } from "@/components/calendar/calendar-defaults";
import { CalendarDescription } from "@/components/calendar/calendar-description";
import { CalendarDisplay } from "@/components/calendar/calendar-display";
import { CalendarDayStartTime } from "@/components/calendar/calendar-day-start-time";
import { CalendarFieldsEmbed } from "@/components/calendar/calendar-fields-embed";
import { CalendarName } from "@/components/calendar/calendar-name";
import { CalendarSlug } from "@/components/calendar/calendar-slug";
import { CalendarStartDay } from "@/components/calendar/calendar-start-day";
import { CalendarTimeFrame } from "@/components/calendar/calendar-time-frame";
import { CalendarTimezoneSetting } from "@/components/calendar/calendar-timezone-setting";
import { SeoPluginEditorLink } from "@/components/seo-plugin-editor-link";
import { Separator } from "@/components/ui/separator";
import { useOutletContext } from "react-router-dom";

export function CalendarEditMain() {
  const [calendar, setCalendar, registerBeforeSave] = useOutletContext();

  return (
    <div className="flex flex-col w-full gap-8">
      <Box>
        <div className="grid w-full">
          <CalendarName calendar={calendar} setCalendar={setCalendar} />
          <Separator />
          <div className="flex flex-col px-6 py-8 w-full gap-10">
            <CalendarSlug calendar={calendar} setCalendar={setCalendar} />
            <CalendarDescription calendar={calendar} setCalendar={setCalendar} />
            <SeoPluginEditorLink url={calendar?.native_edit_url} />
            <CalendarColor calendar={calendar} setCalendar={setCalendar} />
            <CalendarDisplay calendar={calendar} setCalendar={setCalendar} />
            <CalendarTimeFrame calendar={calendar} setCalendar={setCalendar} />
            <CalendarTimezoneSetting calendar={calendar} setCalendar={setCalendar} />
            <CalendarDayStartTime calendar={calendar} setCalendar={setCalendar} />
            <CalendarDefaults calendar={calendar} setCalendar={setCalendar} />
            <CalendarStartDay calendar={calendar} setCalendar={setCalendar} />
          </div>
        </div>
      </Box>
      {/* Fields other plugins add to calendars (ACF, Pods, Yoast, ...) */}
      <CalendarFieldsEmbed
        calendar={calendar}
        registerBeforeSave={registerBeforeSave}
      />
    </div>
  );
}
