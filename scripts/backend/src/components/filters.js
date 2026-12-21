import { useState } from "react";
import { useSearchParams } from "react-router-dom";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";

import { DateWithRange } from "@/components/date-range";
import { useMediaQuery } from "@/hooks/use-media-query";
import { cn } from "@/lib/utils";
import { SearchBox } from "@/components/search-box";
import { __ } from "@wordpress/i18n";
import { ChevronDown, ListFilter } from "lucide-react";

const statuses = {
  live: __("Live", "eventkoi-lite"),
  upcoming: __("Upcoming", "eventkoi-lite"),
  completed: __("Completed", "eventkoi-lite"),
  tbc: __("Date not set", "eventkoi-lite"),
};

const calendars = eventkoi_params.calendars;

export function Filters({
  base,
  table,
  hideDateRange,
  hideCategories,
  filterName,
  queryStatus,
  eventStatus,
  calStatus,
  from,
  to,
  statusFilters,
  hideSearchBox = false,
}) {
  const [searchParams, setSearchParams] = useSearchParams();
  const isPhone = useMediaQuery("(max-width: 639px)");
  const [filtersOpen, setFiltersOpen] = useState(false);

  const activeStatus = eventStatus?.split(",").filter(Boolean) || [];
  const activeCal = calStatus?.split(",").filter(Boolean) || [];

  const getUpdatedParams = (newStatusList) => {
    const params = {};

    if (queryStatus) params.status = queryStatus;
    if (newStatusList.length > 0) params.event_status = newStatusList.join(",");
    if (calStatus) params.calendar = calStatus;
    if (from) params.from = from;
    if (to) params.to = to;

    return params;
  };

  const statusControl = statusFilters && base === "events" && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button
              variant="outline"
              className="flex font-normal w-full sm:w-auto justify-start sm:justify-center"
            >
              <ListFilter aria-hidden="true" className="mr-2 h-4 w-4" />
              {__("Status", "eventkoi-lite")}
              {activeStatus.length > 0 && <> ({activeStatus.length})</>}
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start" className="w-[180px] max-h-[var(--radix-dropdown-menu-content-available-height)] overflow-y-auto">
            <DropdownMenuCheckboxItem
              onClick={() => {
                const all = Object.keys(statuses);
                const params = {
                  ...Object.fromEntries(searchParams.entries()),
                  event_status: all.join(","),
                };
                setSearchParams(params);
              }}
            >
              {__("Select all", "eventkoi-lite")}
            </DropdownMenuCheckboxItem>
            <DropdownMenuCheckboxItem
              onClick={() => {
                const params = {
                  ...Object.fromEntries(searchParams.entries()),
                };
                delete params.event_status;
                setSearchParams(params);
              }}
            >
              {__("Clear selected", "eventkoi-lite")}
            </DropdownMenuCheckboxItem>
            <DropdownMenuSeparator />
            {Object.keys(statuses).map((status) => {
              const isActive = activeStatus.includes(status);

              return (
                <DropdownMenuCheckboxItem
                  key={status}
                  checked={isActive}
                  onCheckedChange={() => {
                    const current = activeStatus.slice(); // clone
                    const next = isActive
                      ? current.filter((s) => s !== status)
                      : [...current, status];

                    const params = {
                      ...Object.fromEntries(searchParams.entries()),
                    };

                    if (next.length > 0) {
                      params.event_status = next.join(",");
                    } else {
                      delete params.event_status;
                    }

                    setSearchParams(params);
                  }}
                >
                  {statuses[status]}
                </DropdownMenuCheckboxItem>
              );
            })}
          </DropdownMenuContent>
        </DropdownMenu>
  );

  const calendarControl = base === "events" && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button
              variant="outline"
              className="flex font-normal w-full sm:w-auto justify-start sm:justify-center"
            >
              <ListFilter aria-hidden="true" className="mr-2 h-4 w-4" />
              {__("Calendar", "eventkoi-lite")}
              {activeCal.length > 0 && <> ({activeCal.length})</>}
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start" className="w-[180px] max-h-[var(--radix-dropdown-menu-content-available-height)] overflow-y-auto">
            <DropdownMenuCheckboxItem
              onClick={() => {
                const all = calendars.map((c) => c.id.toString());
                const params = {
                  ...Object.fromEntries(searchParams.entries()),
                  calendar: all.join(","),
                };
                setSearchParams(params);
              }}
            >
              {__("Select all", "eventkoi-lite")}
            </DropdownMenuCheckboxItem>
            <DropdownMenuCheckboxItem
              onClick={() => {
                const params = {
                  ...Object.fromEntries(searchParams.entries()),
                };
                delete params.calendar;
                setSearchParams(params);
              }}
            >
              {__("Clear selected", "eventkoi-lite")}
            </DropdownMenuCheckboxItem>
            <DropdownMenuSeparator />
            {calendars.map((calendar) => {
              const isActive = activeCal.includes(calendar.id.toString());

              return (
                <DropdownMenuCheckboxItem
                  key={calendar.id}
                  checked={isActive}
                  onCheckedChange={() => {
                    const current = activeCal.slice(); // clone
                    const next = isActive
                      ? current.filter((c) => c !== calendar.id.toString())
                      : [...current, calendar.id.toString()];

                    const params = {
                      ...Object.fromEntries(searchParams.entries()),
                    };

                    if (next.length > 0) {
                      params.calendar = next.join(",");
                    } else {
                      delete params.calendar;
                    }

                    setSearchParams(params);
                  }}
                >
                  {calendar.name}
                </DropdownMenuCheckboxItem>
              );
            })}
          </DropdownMenuContent>
        </DropdownMenu>
  );

  const categoriesControl = !hideCategories && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button
              variant="outline"
              className="flex font-normal w-full sm:w-auto justify-start sm:justify-center"
            >
              <ListFilter aria-hidden="true" className="mr-2 h-4 w-4" />
              {filterName}
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start" className="w-[180px] max-h-[var(--radix-dropdown-menu-content-available-height)] overflow-y-auto" />
        </DropdownMenu>
  );

  // Phones fold several filters into one Filters button.
  const filterCount = [
    statusControl,
    calendarControl,
    categoriesControl,
    !hideDateRange,
  ].filter(Boolean).length;
  const collapse = isPhone && filterCount > 1;
  const activeFilters = (activeStatus.length ? 1 : 0) + (activeCal.length ? 1 : 0) + (from ? 1 : 0);

  const controls = (
    <>
      {statusControl}
      {calendarControl}
      {categoriesControl}
      {!hideDateRange && <DateWithRange />}
    </>
  );

  return (
    <>
      {collapse ? (
        <>
          <Button
            variant="outline"
            className="ek-filters-toggle flex font-normal w-full justify-start gap-1.5"
            aria-expanded={filtersOpen}
            onClick={() => setFiltersOpen((open) => !open)}
          >
            <ListFilter aria-hidden="true" className="h-4 w-4" />
            {__("Filters", "eventkoi-lite")}
            {activeFilters > 0 && (
              <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-foreground px-1.5 text-[11px] font-medium leading-none text-background">
                {activeFilters}
              </span>
            )}
            <ChevronDown
              aria-hidden="true"
              className={cn(
                "ms-auto h-4 w-4 transition-transform",
                filtersOpen && "rotate-180"
              )}
            />
          </Button>
          {filtersOpen && <div className="ek-filters-panel">{controls}</div>}
        </>
      ) : (
        controls
      )}
      {!hideSearchBox && <SearchBox table={table} />}
    </>
  );
}
