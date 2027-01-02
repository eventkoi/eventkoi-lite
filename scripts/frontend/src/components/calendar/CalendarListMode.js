"use client";

import { useRef } from "react";
import { ListView } from "@/components/calendar/list-view";
import { TimezonePicker } from "@/components/timezone-picker";
import { __ } from "@wordpress/i18n";

const buildPaginationItems = (currentPage, totalPages) => {
  if (totalPages <= 1) {
    return [];
  }

  if (totalPages <= 5) {
    return Array.from({ length: totalPages }, (_, index) => index + 1);
  }

  const items = [1];
  const start = Math.max(2, currentPage - 1);
  const end = Math.min(totalPages - 1, currentPage + 1);

  if (start > 2) {
    items.push("ellipsis-left");
  }

  for (let page = start; page <= end; page += 1) {
    items.push(page);
  }

  if (end < totalPages - 1) {
    items.push("ellipsis-right");
  }

  items.push(totalPages);

  return items;
};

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
  page = 1,
  totalPages = 1,
  onPageChange,
}) {
  const containerRef = useRef(null);

  const goToPage = (next) => {
    containerRef.current?.scrollIntoView({ behavior: "auto", block: "start" });
    onPageChange?.(next);
  };

  return (
    <div ref={containerRef}>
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
      {totalPages > 1 && (
        <nav
          className="eventkoi-pagination"
          aria-label={__("Event list pagination", "eventkoi-lite")}
        >
          <div className="wp-block-query-pagination-numbers">
            <ul className="page-numbers">
              {page > 1 && (
                <li>
                  <a
                    className="page-numbers prev"
                    href="#"
                    onClick={(e) => {
                      e.preventDefault();
                      goToPage(page - 1);
                    }}
                  >
                    {__("Previous", "eventkoi-lite")}
                  </a>
                </li>
              )}

              {buildPaginationItems(page, totalPages).map((item, index) => {
                if (typeof item !== "number") {
                  return (
                    <li key={`${item}-${index}`}>
                      <span className="page-numbers dots" aria-hidden="true">
                        &hellip;
                      </span>
                    </li>
                  );
                }

                const isCurrent = item === page;
                return (
                  <li key={item}>
                    {isCurrent ? (
                      // Underlined like the page links around it, so it is
                      // marked up as one: the link to the page you are on.
                      <span
                        className="page-numbers current"
                        role="link"
                        aria-disabled="true"
                        aria-current="page"
                      >
                        {item}
                      </span>
                    ) : (
                      <a
                        className="page-numbers"
                        href="#"
                        onClick={(e) => {
                          e.preventDefault();
                          goToPage(item);
                        }}
                      >
                        {item}
                      </a>
                    )}
                  </li>
                );
              })}

              {page < totalPages && (
                <li>
                  <a
                    className="page-numbers next"
                    href="#"
                    onClick={(e) => {
                      e.preventDefault();
                      goToPage(page + 1);
                    }}
                  >
                    {__("Next", "eventkoi-lite")}
                  </a>
                </li>
              )}
            </ul>
          </div>
        </nav>
      )}
    </div>
  );
}
