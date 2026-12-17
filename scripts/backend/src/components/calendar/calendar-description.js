import { __ } from "@wordpress/i18n";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";

import { Panel } from "@/components/panel";

export function CalendarDescription({ calendar, setCalendar }) {
  return (
    <Panel className="p-0">
      <Label htmlFor="calendar-description">
        {__("Description", "eventkoi-lite")}
      </Label>
      <Textarea
        id="calendar-description"
        value={calendar?.description ?? ""}
        rows={4}
        className="max-w-[422px]"
        onChange={(e) => {
          setCalendar((prevState) => ({
            ...prevState,
            description: e.target.value,
          }));
        }}
      />
      <div className="text-muted-foreground">
        {__("Some themes and plugins show this on the calendar's page.", "eventkoi-lite")}
      </div>
    </Panel>
  );
}
