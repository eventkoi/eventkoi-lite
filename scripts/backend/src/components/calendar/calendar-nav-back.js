import { Link } from "react-router-dom";

import { Heading } from "@/components/heading";
import { Button } from "@/components/ui/button";

import { listAddress } from "@/lib/list-address";
import { __ } from "@wordpress/i18n";
import { ChevronLeft } from "lucide-react";

export function CalendarNavBack({ calendar, setCalendar }) {
  const heading = calendar?.id > 0 ? __("Edit calendar", "eventkoi-lite") : __("Add calendar", "eventkoi-lite");

  return (
    <div className="ek-bar-title flex items-center gap-1 min-w-0 overflow-hidden sm:block sm:space-y-[1px] sm:overflow-visible sm:min-w-[auto]">
      <Button
        variant="link"
        className="p-0 h-auto text-muted-foreground font-normal"
        asChild
      >
        <Link
          to={listAddress("/calendars")}
          aria-label={__("Back to all calendars", "eventkoi-lite")}
          className="min-h-[32px] min-w-[32px] justify-start sm:min-h-0 sm:min-w-0 text-foreground sm:text-muted-foreground"
        >
          <ChevronLeft className="h-5 w-5 sm:mr-2 sm:h-4 sm:w-4" aria-hidden="true" />
          <span className="hidden sm:inline">
            {__("Back to all calendars", "eventkoi-lite")}
          </span>
        </Link>
      </Button>
      <Heading level={3} pageTitle className="min-w-0 sm:pl-6">
        {heading}
      </Heading>
    </div>
  );
}
