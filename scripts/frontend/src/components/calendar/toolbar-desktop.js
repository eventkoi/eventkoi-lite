import { CalendarHeaderPopover } from "@/components/calendar/CalendarHeaderPopover";
import { NavControls } from "@/components/calendar/nav-controls";
import { SearchBox } from "@/components/calendar/search-box";
import { TodayButton } from "@/components/calendar/today-button";
import { SubscribeButton } from "@/components/calendar/subscribe-button";
import { ViewToggle } from "@/components/calendar/view-toggle";
import { Skeleton } from "@/components/ui/skeleton";
import { useEffect, useRef, useState } from "react";
import { WeekPopover } from "./WeekPopover";

export function ToolbarDesktop(props) {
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
    inputRef,
    feedUrl,
    feedWebcal,
  } = props;
  const desktopRef = useRef(null);
  const [isTight, setIsTight] = useState(false);

  useEffect(() => {
    const node = desktopRef.current;
    if (!node || typeof ResizeObserver === "undefined") {
      return;
    }

    const observer = new ResizeObserver((entries) => {
      const entry = entries[0];
      const width = entry?.contentRect?.width || 0;
      setIsTight(width > 0 && width < 980);
    });

    observer.observe(node);

    return () => {
      observer.disconnect();
    };
  }, []);

  const isEmpty =
    !calendar ||
    (Array.isArray(calendar) && calendar.length === 0) ||
    (!Array.isArray(calendar) && Object.keys(calendar).length === 0);

  if (isEmpty) {
    if (isTight) {
      return (
        <div
          ref={desktopRef}
          className="eventkoi-calendar-toolbar ek-toolbar flex-col gap-3 w-full min-w-0"
        >
          <div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-3 min-w-0">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-3 min-w-0 overflow-visible">
              <Skeleton className="h-10 w-24 max-w-full rounded-md" />
              <Skeleton className="h-10 w-32 max-w-full rounded-md" />
              <Skeleton className="h-10 w-20 max-w-full rounded-md" />
            </div>
            <Skeleton className="h-10 w-28 max-w-full rounded-md shrink-0" />
          </div>
          <Skeleton className="h-10 w-full rounded-md" />
        </div>
      );
    }

    return (
      <div
        ref={desktopRef}
        className="eventkoi-calendar-toolbar ek-toolbar flex-nowrap items-center justify-between gap-3 w-full min-w-0"
      >
        {/* Left skeletons: nav + popover + today */}
        <div className="flex items-center gap-2 flex-nowrap min-w-0 shrink-0 overflow-visible">
          <Skeleton className="h-10 w-24 max-w-full rounded-md" /> {/* NavControls */}
          <Skeleton className="h-10 w-32 max-w-full rounded-md" /> {/* Popover */}
          <Skeleton className="h-10 w-20 max-w-full rounded-md" /> {/* Today */}
        </div>

        {/* Right skeletons: search + view toggle */}
        <div className="flex items-center justify-end gap-2 min-w-0 flex-[1_1_0%]">
          <Skeleton className="h-10 w-full max-w-[320px] rounded-md" /> {/* SearchBox */}
          <Skeleton className="h-10 w-28 max-w-full rounded-md shrink-0" />
        </div>
      </div>
    );
  }

  if (isTight) {
    return (
      <div ref={desktopRef} className="eventkoi-calendar-toolbar ek-toolbar flex-col gap-3 w-full min-w-0">
        <div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-3 min-w-0">
          <div className="flex flex-wrap items-center gap-x-2 gap-y-3 min-w-0 overflow-visible">
            <NavControls
                  calendarApi={calendarApi}
                  currentDate={currentDate}
                  setCurrentDate={setCurrentDate}
                  timezone={timezone}
                />
                {display !== "list" && (view === "timeGridWeek" || view === "week") ? (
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
          <div className="flex flex-wrap items-center gap-x-2 gap-y-3 min-w-0">
            <ViewToggle calendarApi={calendarApi} currentDate={currentDate} setCurrentDate={setCurrentDate} timezone={timezone} view={view} setView={setView} display={display} setDisplay={setDisplay} visibleViews={visibleViews} />
          </div>
        </div>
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
          <SubscribeButton feedUrl={feedUrl} feedWebcal={feedWebcal} />
        </div>
      </div>
    );
  }

  return (
    <div
      ref={desktopRef}
      className="eventkoi-calendar-toolbar ek-toolbar flex-nowrap items-center justify-between text-sm gap-3 w-full min-w-0"
    >
      {/* Left: nav + popover + today */}
      <div className="flex items-center gap-2 flex-nowrap min-w-0 shrink-0 overflow-visible">
        <NavControls
              calendarApi={calendarApi}
              currentDate={currentDate}
              setCurrentDate={setCurrentDate}
              timezone={timezone}
            />
            {display !== "list" && (view === "timeGridWeek" || view === "week") ? (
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

      {/* Right: search + subscribe + view toggle */}
      <div className="flex items-center justify-end gap-2 min-w-0 flex-[1_1_0%]">
        <div className="min-w-0 flex-[1_1_220px] max-w-[320px]">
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
        <SubscribeButton feedUrl={feedUrl} feedWebcal={feedWebcal} />
        <ViewToggle calendarApi={calendarApi} currentDate={currentDate} setCurrentDate={setCurrentDate} timezone={timezone} view={view} setView={setView} display={display} setDisplay={setDisplay} visibleViews={visibleViews} />
      </div>
    </div>
  );
}
