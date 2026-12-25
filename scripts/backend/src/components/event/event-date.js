import { makeInert } from "@/lib/make-inert";
import { ProLaunch } from "@/components/dashboard/pro-launch";
import { __ } from "@wordpress/i18n";
import { EventDateRecurring } from "@/components/event/event-date-recurring";
import { EventDateStandard } from "@/components/event/event-date-standard";
import { Heading } from "@/components/heading";
import { Panel } from "@/components/panel";
import { ProBadge } from "@/components/pro-badge";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { useEffect, useState } from "react";

export function EventDate({ showAttributes }) {
  const { event, setEvent } = useEventEditContext();

  // Visible tab is decoupled from event.date_type so users can preview the
  // Recurring tab without it being saved as the event's type.
  const [tabValue, setTabValue] = useState("standard");

  // Recurring is Pro-only. An event made recurring with Pro keeps its dates
  // and repeat rule here: they are shown as locked and never changed on save.
  const isProRecurring = event?.date_type === "recurring";

  const onTabChange = (value) => {
    setTabValue(value);
    // Only persist standard as the saved date_type. Recurring browsing is view-only.
    if (value === "standard") {
      setEvent((prevState) => ({
        ...prevState,
        date_type: "standard",
      }));
    }
  };

  useEffect(() => {
    if (
      !isProRecurring &&
      tabValue === "standard" &&
      (!event.event_days || event.event_days.length === 0)
    ) {
      setEvent((prev) => ({
        ...prev,
        // Default new events to timed (not all-day) — matches Google / Apple
        // / Outlook calendars. User toggles all-day on explicitly when needed.
        event_days: [
          {
            start_date: null,
            end_date: null,
            all_day: false,
          },
        ],
      }));
    }
  }, [tabValue]);

  if (isProRecurring) {
    return (
      <Panel className="eventkoi-recurring-locked gap-2 p-0">
        <Heading level={3}>{__("Recurring event", "eventkoi-lite")}</Heading>
        <p className="text-sm text-muted-foreground">
          {__(
            "This event was made recurring with EventKoi Pro. Its dates and repeat settings are kept as they are and can't be changed in EventKoi Lite. Everything else on this page can be edited.",
            "eventkoi-lite"
          )}
        </p>
      </Panel>
    );
  }

  return (
    <Panel className="gap-3 p-0">
      <Tabs value={tabValue} onValueChange={onTabChange} className="w-full">
        <TabsList className="border border-input rounded-lg mb-4">
          <TabsTrigger value="standard" className="rounded-lg">
            Standard
          </TabsTrigger>
          <TabsTrigger value="recurring" className="rounded-lg">
            Recurring
            <ProBadge
              className={
                tabValue === "recurring"
                  ? "bg-white text-primary [&_svg]:fill-primary"
                  : ""
              }
            />
          </TabsTrigger>
        </TabsList>

        <TabsContent value="standard">
          <EventDateStandard
            event={event}
            setEvent={setEvent}
            showAttributes={showAttributes}
          />
        </TabsContent>

        <TabsContent value="recurring">
          <ProLaunch
            headline={__("Upgrade to access recurring events", "eventkoi-lite")}
            minimal
            className="mb-8 mt-6"
            source="event-recurring"
          />
          <div
            ref={makeInert}
            className="pointer-events-none opacity-60 select-none"
            aria-disabled="true"
          >
            <EventDateRecurring showAttributes={showAttributes} />
          </div>
        </TabsContent>
      </Tabs>
    </Panel>
  );
}
