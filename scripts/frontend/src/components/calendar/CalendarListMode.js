"use client";

import { useEffect, useRef, useState } from "react";
import { ListView } from "@/components/calendar/list-view";
import { TimezonePicker } from "@/components/timezone-picker";
import { __ } from "@wordpress/i18n";
import { Loader2 } from "lucide-react";

export function CalendarListMode({
  events,
  timezone,
  setTimezone,
  timeFormat,
  setTimeFormat,
  showImage,
  showDescription,
  descriptionSource,
  showLocation,
  showTimezone = true,
  borderStyle,
  borderSize,
  loading,
  hasMore,
  loadingMore,
  onLoadMore,
}) {
  const loadMoreRef = useRef(null);
  const onLoadMoreRef = useRef(onLoadMore);
  onLoadMoreRef.current = onLoadMore;

  // "The end" only makes sense once scrolling has added something.
  const [hasLoadedMore, setHasLoadedMore] = useState(false);
  useEffect(() => {
    if (loadingMore) setHasLoadedMore(true);
  }, [loadingMore]);

  // Watches the end of the list again after every batch, so a tall screen
  // keeps filling. A failed request adds no events, so it waits for the next
  // scroll instead of asking over and over.
  useEffect(() => {
    const node = loadMoreRef.current;
    if (!hasMore || !node) {
      return undefined;
    }

    const observer = new IntersectionObserver((entries) => {
      if (entries[0]?.isIntersecting) {
        onLoadMoreRef.current?.();
      }
    });

    observer.observe(node);
    return () => observer.disconnect();
  }, [hasMore, events]);

  return (
    <>
      {showTimezone && (
        <div className="eventkoi-calendar-list-meta flex justify-end pt-4 text-sm text-foreground">
          <TimezonePicker
            timezone={timezone}
            setTimezone={setTimezone}
            timeFormat={timeFormat}
            setTimeFormat={setTimeFormat}
          />
        </div>
      )}
      <ListView
        events={events}
        timezone={timezone}
        showImage={showImage}
        showDescription={showDescription}
        descriptionSource={descriptionSource}
        showLocation={showLocation}
        borderStyle={borderStyle}
        borderSize={borderSize}
        timeFormat={timeFormat}
        loading={loading}
      />
      {hasMore && !loadingMore && (
        <div className="py-3 text-center text-xs text-muted-foreground">
          {__("Scroll to load more events", "eventkoi-lite")}
        </div>
      )}
      <div ref={loadMoreRef} className="h-2 w-full" aria-hidden="true" />
      {loadingMore && (
        <div
          className="py-4 text-sm text-muted-foreground flex items-center justify-center gap-2"
          role="status"
          aria-live="polite"
        >
          <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
          {__("Loading more events…", "eventkoi-lite")}
        </div>
      )}
      {!loading &&
        !loadingMore &&
        !hasMore &&
        hasLoadedMore &&
        events?.length > 0 && (
          <div
            className="py-4 text-center text-sm text-muted-foreground"
            role="status"
            aria-live="polite"
          >
            {__("You’ve reached the end of the list.", "eventkoi-lite")}
          </div>
        )}
    </>
  );
}
