import { __, sprintf } from "@wordpress/i18n";

import { Button } from "@/components/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/ui/command";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useCommandState } from "cmdk";
import { formatTimezoneLabel, safeNormalizeTimeZone } from "@/lib/date-utils";
import {
  filterTimezone,
  groupTimezones,
  timezoneKeywords,
} from "@/lib/utils";
import { Check, Globe } from "lucide-react";
import { useState } from "react";


// A plain line between regions. The list may only hold options and groups,
// and like the old separator it hides while searching.
function GroupDivider() {
  const search = useCommandState((state) => state.search);
  return search ? null : <div className="-mx-1 h-px bg-border" />;
}

export function TimezonePicker({
  timezone,
  setTimezone,
  timeFormat,
  setTimeFormat,
}) {
  const [open, setOpen] = useState(false);
  const tzGroups = groupTimezones();

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          variant="ghost"
          aria-haspopup="listbox"
          aria-expanded={open}
          aria-controls="timezone-listbox"
          aria-label={sprintf(
            /* translators: %s: current timezone label */
            __(
              "Current timezone: %s. Press Enter or Space to change.",
              "eventkoi-lite"
            ),
            formatTimezoneLabel(timezone, timeFormat)
          )}
          data-label={formatTimezoneLabel(timezone, timeFormat)}
          className="eventkoi-calendar-timezone inline-flex bg-transparent border-none cursor-pointer w-auto h-auto p-0 font-normal text-foreground"
        >
          <Globe
            className="eventkoi-calendar-timezone-icon h-4 w-4 shrink-0 me-1.5 text-muted-foreground"
            aria-hidden="true"
          />
          <span className="sr-only">
            {formatTimezoneLabel(timezone, timeFormat)}
          </span>
        </Button>
      </PopoverTrigger>

      <PopoverContent
        align="end"
        className="ek-menu !z-[2147483647] p-0 w-[280px] overflow-hidden"
        aria-label={__("Select a timezone", "eventkoi-lite")}
      >
        <Command filter={filterTimezone}>
          {/* Tabs ABOVE the search input */}
          <div className="">
            <Tabs
              value={timeFormat}
              onValueChange={setTimeFormat}
              aria-label={__("Time format selection", "eventkoi-lite")}
              className="ek-menu-tabs w-full border-0 border-b border-solid border-border"
            >
              <TabsList className="flex h-10 w-full gap-0 p-0 shadow-none rounded-none border-none bg-transparent">
                <TabsTrigger aria-controls={undefined}
                  value="12"
                  className="h-full flex-1 rounded-none border-none bg-transparent text-foreground hover:bg-muted hover:text-foreground data-[state=active]:bg-primary data-[state=active]:text-primary-foreground data-[state=active]:hover:bg-primary data-[state=active]:hover:text-primary-foreground data-[state=active]:font-semibold data-[state=active]:shadow-none shadow-none cursor-pointer"
                >
                  {__("12hr (AM/PM)", "eventkoi-lite")}
                </TabsTrigger>
                <TabsTrigger aria-controls={undefined}
                  value="24"
                  className="h-full flex-1 rounded-none border-none bg-transparent text-foreground hover:bg-muted hover:text-foreground data-[state=active]:bg-primary data-[state=active]:text-primary-foreground data-[state=active]:hover:bg-primary data-[state=active]:hover:text-primary-foreground data-[state=active]:font-semibold data-[state=active]:shadow-none shadow-none cursor-pointer"
                >
                  {__("24hr", "eventkoi-lite")}
                </TabsTrigger>
              </TabsList>
            </Tabs>
          </div>
          <CommandInput
            placeholder={__("Search timezone...", "eventkoi-lite")}
            className="h-auto border-none focus:border-none focus:border-transparent focus:border-[0px] focus:shadow-none"
          />
          <CommandList
            id="timezone-listbox"
            role="listbox"
            aria-label={__("Select a timezone", "eventkoi-lite")}
            className="overflow-y-auto border-0"
          >
            <CommandEmpty>{__("No timezone found.", "eventkoi-lite")}</CommandEmpty>

            {Object.entries(tzGroups).map(([region, tzList], index, array) => (
              <div key={region}>
                <CommandGroup
                  heading={
                    <span className="py-1 text-sm font-medium text-foreground">
                      {region}
                    </span>
                  }
                >
                  {tzList.map((tz) => (
                    <CommandItem
                      key={tz.value}
                      keywords={timezoneKeywords(tz)}
                      role="option"
                      aria-selected={timezone === tz.value}
                      onSelect={() => {
                        const normalized = safeNormalizeTimeZone(tz.value);
                        setTimezone(normalized);

                        const params = new URLSearchParams(
                          window.location.search
                        );
                        params.set("tz", tz.value);
                        window.history.replaceState({}, "", `?${params}`);

                        setOpen(false);
                      }}
                      className="ek-menu-item cursor-pointer justify-between gap-2 aria-selected:bg-accent aria-selected:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none rounded-sm"
                    >
                      <span className="min-w-0 break-words">{tz.label}</span>
                      {timezone === tz.value && (
                        <Check className="h-4 w-4 shrink-0" aria-hidden="true" />
                      )}
                    </CommandItem>
                  ))}
                </CommandGroup>

                {/* Only add separator if not last group */}
                {index < array.length - 1 && <GroupDivider />}
              </div>
            ))}
          </CommandList>
        </Command>
        <span className="sr-only" aria-live="polite">
          {sprintf(
            /* translators: %s: selected timezone label */
            __("Selected timezone: %s", "eventkoi-lite"),
            formatTimezoneLabel(timezone, timeFormat)
          )}
        </span>
      </PopoverContent>
    </Popover>
  );
}
