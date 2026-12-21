import { __ } from "@wordpress/i18n";

import { Label } from "@/components/ui/label";

import { Panel } from "@/components/panel";

import { CopyValueBox } from "@/components/copy-value-box";

export function CalendarLink({ calendar, setCalendar }) {

  return (
    <Panel className="p-0">
      <Label>{__("Calendar link", "eventkoi-lite")}</Label>
      <CopyValueBox
        value={calendar?.url}
        label={__("Calendar link", "eventkoi-lite")}
        className="max-w-[422px]"
        disabled={!calendar.url}
      />
    </Panel>
  );
}
