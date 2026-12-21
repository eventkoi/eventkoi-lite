import { Box } from "@/components/box";
import { EventCalendar } from "@/components/event/event-calendar";
import { EventTaxonomies } from "@/components/event/event-taxonomies";
import { EventDate } from "@/components/event/event-date";
import { EventDescription } from "@/components/event/event-description";
import { EventImage } from "@/components/event/event-image";
import { EventLocation } from "@/components/event/event-location";
import { EventExcerpt } from "@/components/event/event-excerpt";
import { EventMetaboxEmbed } from "@/components/event/event-metabox-embed";
import { EventName } from "@/components/event/event-name";
import { EventPermalink } from "@/components/event/event-slug";
import { EventTemplate } from "@/components/event/event-template";
import { AttendanceModeSelector } from "@/components/event/attendance-mode-selector";
import { Heading } from "@/components/heading";
import { ProLaunch } from "@/components/dashboard/pro-launch";
import { ShortcodeBox } from "@/components/ShortcodeBox";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { APIProvider } from "@vis.gl/react-google-maps";
import { __ } from "@wordpress/i18n";
import { useState } from "react";

export function EventEditMain() {
  const { event, setEvent, settings } = useEventEditContext();
  const gmapApiKey = settings?.gmap_api_key;
  const [showAttributes, setShowAttributes] = useState(false);

  return (
    <div className="flex flex-col w-full gap-8">
      {/* A page-wide view option: it shows the shortcode boxes in every card. */}
      <div className="flex justify-end -mb-4">
        <div className="flex items-center gap-2">
          <Label
            htmlFor="show-attrs"
            className="font-normal text-[12px] text-muted-foreground"
          >
            {__("Show block attributes", "eventkoi-lite")}{" "}
            {__("and shortcodes", "eventkoi-lite")}
          </Label>
          <Switch
            id="show-attrs"
            checked={showAttributes}
            onCheckedChange={setShowAttributes}
          />
        </div>
      </div>

      <Box container className="flex flex-col gap-3">
        <EventName />
        <EventPermalink />
        <div className="pt-3">
          <EventExcerpt />
        </div>
        {showAttributes && (
          <div className="text-sm text-muted-foreground">
            <ShortcodeBox
              attribute="event_excerpt"
              data="excerpt"
              eventId={event?.id}
            />
          </div>
        )}
      </Box>

      {/* Event Date */}
      <Box container>
        <EventDate showAttributes={showAttributes} />
      </Box>

      {/* Attendance Mode */}
      <Box container>
        <AttendanceModeSelector event={event} setEvent={setEvent} />
      </Box>

      {/* Location + optional GMap + shortcode */}
      <Box container>
        <Heading level={3}>{__("Location details", "eventkoi-lite")}</Heading>
        {gmapApiKey ? (
          <APIProvider apiKey={gmapApiKey}>
            <EventLocation />
          </APIProvider>
        ) : (
          <EventLocation />
        )}
        {showAttributes && (
          <ShortcodeBox
            attribute="event_location"
            data="location"
            eventId={event?.id}
          />
        )}
      </Box>

      {/* Additional details */}
      <Box container className="gap-10">
        <Heading level={3}>{__("Additional details", "eventkoi-lite")}</Heading>
        <EventImage />
        {showAttributes && (
          <div className="text-sm text-muted-foreground -mt-6">
            <ShortcodeBox
              attribute="event_image"
              data="image"
              eventId={event?.id}
            />
          </div>
        )}
        <EventDescription />
        {showAttributes && (
          <div className="text-sm text-muted-foreground -mt-6">
            <ShortcodeBox
              attribute="event_details"
              data="details"
              eventId={event?.id}
            />
          </div>
        )}
        <EventTemplate disabled />
        <EventCalendar disabled />
        {showAttributes && (
          <div className="text-sm text-muted-foreground -mt-6">
            <ShortcodeBox
              attribute="event_calendar"
              data="calendar"
              eventId={event?.id}
            />
          </div>
        )}
        <ProLaunch
          headline={__("Upgrade to switch event templates and calendars", "eventkoi-lite")}
          minimal
          source="event-templates"
        />
      </Box>

      {/* Third-party taxonomies (only renders when the site registered any) */}
      <EventTaxonomiesBox showAttributes={showAttributes} />

      {/* Metaboxes other plugins add (ACF, Pods, Yoast, ...) in one panel */}
      <EventMetaboxEmbed />
    </div>
  );
}

function EventTaxonomiesBox({ showAttributes }) {
  const { event } = useEventEditContext();
  const hasTaxonomies =
    Array.isArray(event?.custom_taxonomies) &&
    event.custom_taxonomies.some(
      (item) => Array.isArray(item.terms) && item.terms.length > 0
    );

  if (!hasTaxonomies) {
    return null;
  }

  // No wrapper box or generic heading: each taxonomy renders its own
  // container titled with its own name.
  return <EventTaxonomies showAttributes={showAttributes} />;
}
