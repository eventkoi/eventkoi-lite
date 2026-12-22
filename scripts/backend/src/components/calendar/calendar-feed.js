import { __ } from "@wordpress/i18n";

import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";

import { Panel } from "@/components/panel";

import { CalendarPlus } from "lucide-react";
import { CopyValueBox } from "@/components/copy-value-box";

export function CalendarFeed({ calendar }) {
  const feedUrl = calendar?.feed_url || "";
  const webcalUrl = calendar?.feed_webcal_url || "";

  return (
    <Panel className="p-0">
      <Label>{__("Calendar subscription (iCal)", "eventkoi-lite")}</Label>
      <p className="text-sm text-muted-foreground mb-2 max-w-[422px]">
        {__(
          "Share this link so visitors can subscribe in Apple or Google Calendar. The feed updates automatically as events change.",
          "eventkoi-lite",
        )}
      </p>
      <CopyValueBox
        value={feedUrl}
        label={__("Calendar subscription (iCal)", "eventkoi-lite")}
        className="max-w-[422px]"
        disabled={!feedUrl}
      />
      {webcalUrl ? (
        <div className="mt-3">
          <Button
            variant="outline"
            type="button"
            disabled={!webcalUrl}
            onClick={() => {
              if (webcalUrl) window.location.href = webcalUrl;
            }}
          >
            <CalendarPlus aria-hidden="true" className="mr-2 h-4 w-4" />
            {__("Subscribe", "eventkoi-lite")}
          </Button>
        </div>
      ) : null}
    </Panel>
  );
}
