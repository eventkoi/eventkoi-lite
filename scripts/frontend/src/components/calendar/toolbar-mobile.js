import { CalendarHeaderPopover } from "@/components/calendar/CalendarHeaderPopover";
import { NavControls } from "@/components/calendar/nav-controls";
import { SearchBox } from "@/components/calendar/search-box";
import { SubscribeButton } from "@/components/calendar/subscribe-button";
import { TodayButton } from "@/components/calendar/today-button";
import { ViewToggle } from "@/components/calendar/view-toggle";
import { Skeleton } from "@/components/ui/skeleton";
import { useRef } from "react";
import { WeekPopover } from "./WeekPopover";

export function ToolbarMobile(props) {
  const {
    calendar,
    calendarApi,
    currentDate,
    setCurrentDate,
    view,
    setView,
    display,
    setDisplay,
    visibleViews,
    isTodayInRange,
    search,
    setSearch,
    open,
    setOpen,
    events,
    filteredResults,
    paginatedResults,
    totalPages,
    page,
    setPage,
    timezone,
    timeFormat,
    searchScope,
    searching,
    onSearchScopePrev,
    onSearchScopeNext,
    feedUrl,
    feedWebcal,
  } = props;

  const inputRef = useRef(null);
  const isWeek =
    display !== "list" && (view === "timeGridWeek" || view === "week");

  const isEmpty =
    !calendar ||
    (Array.isArray(calendar) && calendar.length === 0) ||
    (!Array.isArray(calendar) && Object.keys(calendar).length === 0);

  if (isEmpty) {
    return (
      <div className="eventkoi-calendar-toolbar ek-toolbar ek-toolbar-phone flex-col w-full gap-3">
        <div className="flex items-center gap-2">
          <Skeleton className="h-10 w-20 rounded-md" /> {/* NavControls */}
          <Skeleton className="h-10 flex-1 rounded-md" /> {/* Month */}
          <Skeleton className="h-10 w-16 rounded-md" /> {/* Today */}
        </div>
        <Skeleton className="h-10 w-full rounded-md" /> {/* ViewToggle */}
        <Skeleton className="h-10 w-full rounded-md" /> {/* Search */}
      </div>
    );
  }

  return (
    <div className="eventkoi-calendar-toolbar ek-toolbar ek-toolbar-phone flex-col w-full gap-3">
      {/* Row 1: arrows, month, Today. The month takes the spare room. */}
      <div className="ek-toolbar-when flex items-center gap-2 min-w-0">
        <NavControls
          calendarApi={calendarApi}
          currentDate={currentDate}
          setCurrentDate={setCurrentDate}
          timezone={timezone}
        />
        {isWeek ? (
          <WeekPopover
            calendarApi={calendarApi}
            currentDate={currentDate}
            setCurrentDate={setCurrentDate}
          />
        ) : (
          <CalendarHeaderPopover
            calendarApi={calendarApi}
            currentDate={currentDate}
            setCurrentDate={setCurrentDate}
            timezone={timezone}
          />
        )}
        <TodayButton
          calendarApi={calendarApi}
          setCurrentDate={setCurrentDate}
          isTodayInRange={isTodayInRange}
        />
      </div>

      {/* Row 2: the view switch, full width. */}
      <ViewToggle calendarApi={calendarApi} currentDate={currentDate} setCurrentDate={setCurrentDate} timezone={timezone} view={view} setView={setView} display={display} setDisplay={setDisplay} visibleViews={visibleViews} />

      {/* Row 3: search, always open, with Subscribe as an icon beside it. */}
      <div className="flex items-center gap-2 w-full min-w-0">
        <div className="min-w-0 flex-1">
          <SearchBox
            inputRef={inputRef}
            search={search}
            setSearch={setSearch}
            open={open}
            setOpen={setOpen}
            events={events}
            filteredResults={filteredResults}
            paginatedResults={paginatedResults}
            totalPages={totalPages}
            page={page}
            setPage={setPage}
            timezone={timezone}
            timeFormat={timeFormat}
            searchScope={searchScope}
            searching={searching}
            onSearchScopePrev={onSearchScopePrev}
            onSearchScopeNext={onSearchScopeNext}
          />
        </div>
        <SubscribeButton feedUrl={feedUrl} feedWebcal={feedWebcal} compact />
      </div>
    </div>
  );
}
