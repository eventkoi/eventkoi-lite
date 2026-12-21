import { __ } from "@wordpress/i18n";

import { Label } from "@/components/ui/label";

import { Panel } from "@/components/panel";

import { CopyValueBox } from "@/components/copy-value-box";

export function CalendarShortcode({ calendar, setCalendar }) {

  return (
    <Panel className="p-0">
      <Label>{__("Shortcode", "eventkoi-lite")}</Label>
      <CopyValueBox
        value={calendar?.shortcode}
        label={__("Shortcode", "eventkoi-lite")}
        className="max-w-[260px]"
        disabled={!calendar.url}
      />
    </Panel>
  );
}
