import { Heading } from "@/components/heading";
import { Button } from "@/components/ui/button";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { __ } from "@wordpress/i18n";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { Link, useLocation, useParams } from "react-router-dom";

export function EventNavBack() {
  const { event } = useEventEditContext();
  const { timestamp } = useParams();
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

  return (
    <div className="ek-bar-title flex flex-row items-center gap-1 sm:flex-col sm:items-start sm:gap-[1px] min-w-0 overflow-hidden sm:flex-shrink-0">
      {/* Desktop breadcrumb (hidden on small screens) */}
      <div className="flex items-center gap-1 text-muted-foreground text-sm font-normal">
        {isEditingInstance ? (
          <div className="hidden xl:flex items-center gap-2 pl-6">
            <Link
              to="/events"
              className="text-foreground hover:underline flex items-center gap-1"
            >
              {__("Back to all events", "eventkoi-lite")}
            </Link>
            <ChevronRight aria-hidden="true" className="w-4 h-4" />
            <Link
              to={`/events/${event?.id}/instances`}
              className="text-foreground hover:underline"
            >
              {__("Recurring event instances table", "eventkoi-lite")}
            </Link>
            <ChevronRight aria-hidden="true" className="w-4 h-4" />
            <span className="text-muted-foreground">{__("Edit event instance", "eventkoi-lite")}</span>
          </div>
        ) : (
          <Button
            variant="link"
            className="p-0 h-auto text-muted-foreground font-normal"
            asChild
          >
            <Link
              to="/events"
              aria-label={__("Back to all events", "eventkoi-lite")}
              className="min-h-[32px] min-w-[32px] justify-start sm:min-h-0 sm:min-w-0 text-foreground sm:text-muted-foreground"
            >
              <ChevronLeft className="h-5 w-5 sm:mr-2 sm:h-4 sm:w-4" aria-hidden="true" />
              <span className="hidden sm:inline">
                {__("Back to all events", "eventkoi-lite")}
              </span>
            </Link>
          </Button>
        )}
      </div>

      {/* Mobile back link (only visible on small screens) */}
      {isEditingInstance && (
        <div className="flex xl:hidden items-center text-sm text-muted-foreground font-normal pl-0">
          <Link
            to={`/events/${event?.id}/instances`}
            className="hover:underline flex items-center gap-1"
          >
            <ChevronLeft aria-hidden="true" className="h-4 w-4" />
            {__("Back", "eventkoi-lite")}
          </Link>
        </div>
      )}

      {/* Heading — always visible, truncates on small screens */}
      <div>
        <Heading
          level={3}
          pageTitle
          className={
            isEditingInstance
              ? "mt-[2px] pl-2 xl:pl-6 truncate"
              : "mt-[2px] min-w-0 sm:pl-6 truncate"
          }
        >
          {heading}
        </Heading>
      </div>
    </div>
  );
}
