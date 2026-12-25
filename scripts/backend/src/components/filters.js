import { useState } from "react";
import { useSearchParams } from "react-router-dom";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";

import { DateWithRange } from "@/components/date-range";
import { useMediaQuery } from "@/hooks/use-media-query";
import { cn } from "@/lib/utils";
import { SearchBox } from "@/components/search-box";
import { Check, ChevronDown, ListFilter } from "lucide-react";
import { __ } from "@wordpress/i18n";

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

  // Single active status — temporal statuses are mutually exclusive.
  const activeStatus = eventStatus?.split(",").filter(Boolean)[0] || "";
  const activeCal = calStatus?.split(",").filter(Boolean) || [];

  const setStatus = (status) => {
    const params = { ...Object.fromEntries(searchParams.entries()) };
    if (status) {
      params.event_status = status;
    } else {
      delete params.event_status;
    }
    delete params.page;
    setSearchParams(params);
  };

  const statusControl = statusFilters && base === "events" && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button
              variant="outline"
              className="flex font-normal w-full sm:w-auto justify-start sm:justify-center gap-1.5"
            >
              <ListFilter aria-hidden="true" className="h-4 w-4" />
              {activeStatus
                ? statuses[activeStatus] ?? __("Status", "eventkoi-lite")
                : __("Status", "eventkoi-lite")}
              {activeStatus && (
                <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-foreground px-1.5 text-[11px] font-medium leading-none text-background">
                  1
                </span>
              )}
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start" className="w-[180px] max-h-[var(--radix-dropdown-menu-content-available-height)] overflow-y-auto">
            {Object.keys(statuses).map((status) => {
              const isActive = activeStatus === status;
              return (
                <DropdownMenuItem
                  key={status}
                  onSelect={() => setStatus(isActive ? "" : status)}
                  className="flex items-center justify-between cursor-pointer"
                >
                  {statuses[status]}
                  {isActive && <Check aria-hidden="true" className="h-4 w-4 shrink-0" />}
                </DropdownMenuItem>
              );
            })}
            {activeStatus && (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                  onSelect={() => setStatus("")}
                  className="text-muted-foreground cursor-pointer"
                >
                  {__("Clear", "eventkoi-lite")}
                </DropdownMenuItem>
              </>
            )}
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
            <DropdownMenuItem
              onSelect={() => {
                const all = calendars.map((c) => c.id.toString());
                const params = {
                  ...Object.fromEntries(searchParams.entries()),
                  calendar: all.join(","),
                };
                delete params.page;
                setSearchParams(params);
              }}
              className="cursor-pointer"
            >
              {__("Select all", "eventkoi-lite")}
            </DropdownMenuItem>
            <DropdownMenuItem
              onSelect={() => {
                const params = {
                  ...Object.fromEntries(searchParams.entries()),
                };
                delete params.calendar;
                delete params.page;
                setSearchParams(params);
              }}
              className="text-muted-foreground cursor-pointer"
            >
              {__("Clear selected", "eventkoi-lite")}
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            {calendars.map((calendar) => {
              const isActive = activeCal.includes(calendar.id.toString());

              return (
                <DropdownMenuItem
                  key={calendar.id}
                  onSelect={(e) => {
                    e.preventDefault();
                    const current = activeCal.slice();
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
                    delete params.page;

                    setSearchParams(params);
                  }}
                  className="flex items-center justify-between cursor-pointer"
                >
                  {calendar.name}
                  {isActive && <Check aria-hidden="true" className="h-4 w-4 shrink-0" />}
                </DropdownMenuItem>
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
  const activeFilters = (activeStatus ? 1 : 0) + (activeCal.length ? 1 : 0) + (from ? 1 : 0);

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
