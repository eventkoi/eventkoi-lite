import { Heading } from "@/components/heading";
import { Button } from "@/components/ui/button";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { listAddress } from "@/lib/list-address";
import { __ } from "@wordpress/i18n";
import { ChevronLeft } from "lucide-react";
import { Link, useLocation } from "react-router-dom";

export function EventNavBack() {
  const { event } = useEventEditContext();
  const location = useLocation();

  const isEditingInstance = location.pathname.includes("/instances/edit/");
  // A new event is saved as a draft right away, so it has an ID before the
  // person has finished adding it: the route says what they are doing.
  const isAdding = /^\/events\/add(\/|$)/.test(location.pathname);
  const heading = isEditingInstance
    ? __("Edit event instance", "eventkoi-lite")
    : event?.id > 0 && !isAdding
    ? __("Edit event", "eventkoi-lite")
    : __("Add event", "eventkoi-lite");

  const backTo = isEditingInstance ? `/events/${event?.id}/instances` : listAddress("/events");
  const backLabel = isEditingInstance
    ? __("Back to recurring instances", "eventkoi-lite")
    : __("Back to all events", "eventkoi-lite");

  return (
    <div className="ek-bar-title flex flex-row items-center gap-1 sm:flex-col sm:items-start sm:gap-[1px] min-w-0 overflow-hidden sm:flex-shrink-0">
      <div className="flex items-center gap-1 text-muted-foreground text-sm font-normal">
        <Button
          variant="link"
          className="p-0 h-auto text-muted-foreground font-normal"
          asChild
        >
          <Link
            to={backTo}
            aria-label={backLabel}
            className="min-h-[32px] min-w-[32px] justify-start sm:min-h-0 sm:min-w-0 text-foreground sm:text-muted-foreground"
          >
            <ChevronLeft className="h-5 w-5 sm:mr-2 sm:h-4 sm:w-4" aria-hidden="true" />
            <span className="hidden sm:inline">{backLabel}</span>
          </Link>
        </Button>
      </div>

      <div className="min-w-0">
        <Heading level={3} pageTitle className="mt-[2px] min-w-0 sm:pl-6 truncate">
          {heading}
        </Heading>
      </div>
    </div>
  );
}
