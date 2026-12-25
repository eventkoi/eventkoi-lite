import { __, _n, sprintf } from "@wordpress/i18n";
import { BulkActions } from "@/components/bulk-actions";
import { Filters } from "@/components/filters";
import { Pagination } from "@/components/pagination";
import { RowsPerPage } from "@/components/rows-per-page";
import { StatusFilters } from "@/components/status-filters";
import { TablePage } from "@/components/table-page";
import { TableSelectedRows } from "@/components/table-selected-rows";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
  useScrollFade,
} from "@/components/ui/table";
import { cn } from "@/lib/utils";
import {
  flexRender,
  getCoreRowModel,
  getExpandedRowModel,
  getFilteredRowModel,
  getPaginationRowModel,
  getSortedRowModel,
  useReactTable,
} from "@tanstack/react-table";
import { useEffect, useRef, useState } from "react";
import { useSearchParams } from "react-router-dom";

// Columns whose header shows no text still need a name for screen readers.
const emptyHeaderNames = {
  select: __("Select", "eventkoi-lite"),
  actions: __("Actions", "eventkoi-lite"),
};

export function DataTable({
  data,
  columns,
  empty,
  hideStatusFilters,
  hideDateRange,
  hideCategories,
  hideBottomBar,
  hideBottomSelected,
  gap,
  base,
  compact,
  isLoading,
  fetchResults,
  activeId,
  statusFilters,
  filterName,
  addTo,
  queryStatus,
  eventStatus,
  calStatus,
  from,
  to,
  defaultSort,
  customTopLeft,
  customTopRight,
  topLeftExtra,
  hideTableBorder = false,
  tableClassName = "",
  hideSearchBox = false,
  label,
  statusCounts,
  refreshStatusCounts,
  titleColumnWidth,
  statusFiltersBelowControls = false,
  getSubRows,
  rowClassName,
  enableRowSelection = true,
  hideToolbar = false,
  // Keep page, rows, sorting and search in the address, so coming back to the
  // list opens it as it was left.
  keepInAddress = false,
}) {
  const [searchParams, setSearchParams] = useSearchParams();
  const kept = keepInAddress ? searchParams : new URLSearchParams();
  const searchColumn = columns[1]?.id || columns[1]?.accessorKey;
  const [sorting, setSorting] = useState(() =>
    columns.some((column) => column.accessorKey === kept.get("orderby"))
      ? [{ id: kept.get("orderby"), desc: kept.get("order") !== "asc" }]
      : defaultSort
  );
  const [pagination, setPagination] = useState(() => ({
    pageIndex: Math.max(0, (parseInt(kept.get("page"), 10) || 1) - 1),
    pageSize: [10, 20, 30, 40, 50].includes(Number(kept.get("per_page")))
      ? Number(kept.get("per_page"))
      : 10,
  }));
  const [expanded, setExpanded] = useState({});
  const [columnFilters, setColumnFilters] = useState(() =>
    kept.get("search") ? [{ id: searchColumn, value: kept.get("search") }] : []
  );
  const [columnVisibility, setColumnVisibility] = useState({});
  const [rowSelection, setRowSelection] = useState({});

  const table = useReactTable({
    data,
    columns,
    onSortingChange: setSorting,
    onColumnFiltersChange: setColumnFilters,
    onPaginationChange: setPagination,
    // Loading the events counts as a change of data: do not jump to page 1.
    autoResetPageIndex: !keepInAddress,
    getCoreRowModel: getCoreRowModel(),
    getPaginationRowModel: getPaginationRowModel(),
    ...(getSubRows
      ? {
          getSubRows,
          getExpandedRowModel: getExpandedRowModel(),
          onExpandedChange: setExpanded,
          paginateExpandedRows: false,
        }
      : {}),
    getSortedRowModel: getSortedRowModel(),
    getFilteredRowModel: getFilteredRowModel(),
    onColumnVisibilityChange: setColumnVisibility,
    onRowSelectionChange: setRowSelection,
    enableRowSelection,
    state: {
      sorting,
      pagination,
      columnFilters,
      columnVisibility,
      rowSelection,
      ...(getSubRows ? { expanded } : {}),
    },
  });


  const searchValue = String(
    columnFilters.find((filter) => filter.id === searchColumn)?.value || ""
  );
  const sortKey = sorting?.[0] ? `${sorting[0].id}:${sorting[0].desc}` : "";
  const narrowedBy = [
    ...["status", "event_status", "calendar", "from", "to"].map(
      (key) => searchParams.get(key) || ""
    ),
    searchValue,
    sortKey,
  ].join("|");
  const narrowedByRef = useRef(narrowedBy);

  // Another filter, search or order starts at the first page.
  useEffect(() => {
    if (!keepInAddress || narrowedByRef.current === narrowedBy) return;
    narrowedByRef.current = narrowedBy;
    setPagination((prev) => ({ ...prev, pageIndex: 0 }));
  }, [keepInAddress, narrowedBy]);

  // The last page can disappear, for example after moving events to trash.
  const pageCount = table.getPageCount();
  useEffect(() => {
    if (!keepInAddress || isLoading || !data?.length) return;
    if (pageCount < 1) return;
    setPagination((prev) =>
      prev.pageIndex >= pageCount ? { ...prev, pageIndex: pageCount - 1 } : prev
    );
  }, [keepInAddress, isLoading, data, pageCount, pagination.pageIndex]);

  useEffect(() => {
    if (!keepInAddress) return;
    const next = new URLSearchParams(searchParams);
    const put = (key, value, isDefault) =>
      isDefault ? next.delete(key) : next.set(key, value);
    const sort = sorting?.[0];
    const usual = defaultSort?.[0];
    const isUsualSort =
      !sort || (sort.id === usual?.id && sort.desc === usual?.desc);
    put("page", String(pagination.pageIndex + 1), pagination.pageIndex === 0);
    put("per_page", String(pagination.pageSize), pagination.pageSize === 10);
    put("search", searchValue, !searchValue.trim());
    put("orderby", sort?.id, isUsualSort);
    put("order", sort?.desc ? "desc" : "asc", isUsualSort);
    if (next.toString() !== searchParams.toString()) {
      setSearchParams(next, { replace: true });
    }
  }, [keepInAddress, pagination, searchValue, sortKey, searchParams]);

  // Screen readers hear how many rows a search found, once typing pauses.
  const [searched, setSearched] = useState(null);
  const [searchNote, setSearchNote] = useState("");
  const foundCount = table.getFilteredRowModel().rows.length;

  useEffect(() => {
    if (searched === null || isLoading) return undefined;
    const timer = setTimeout(() => {
      setSearchNote(
        foundCount > 0
          ? sprintf(
              /* translators: %s: number of rows found */
              _n("%s result found", "%s results found", foundCount, "eventkoi-lite"),
              foundCount.toLocaleString()
            )
          : __("No results found", "eventkoi-lite")
      );
    }, 900);
    return () => clearTimeout(timer);
  }, [searched, foundCount, isLoading]);

  const statusRef = useRef(null);
  const statusMask = useScrollFade(statusRef);
  const showFoot = !hideBottomBar && table.getRowModel().rows?.length > 0;
  const activeStatusKey = searchParams.get("status") || "all";

  // Phones swipe the status tabs sideways: keep the current one in view.
  useEffect(() => {
    const el = statusRef.current;
    if (!el || el.scrollWidth <= el.clientWidth) return;
    const active = el.querySelector('[aria-current="page"]');
    if (!active) return;
    const box = el.getBoundingClientRect();
    const item = active.getBoundingClientRect();
    if (item.right > box.right) el.scrollLeft += item.right - box.right + 24;
    else if (item.left < box.left) el.scrollLeft += item.left - box.left - 24;
  }, [activeStatusKey, statusCounts]);
  return (
    // One zero-minimum column, so a wide table scrolls inside its card instead
    // of stretching the page.
    <div
      className={cn(
        "ek-data-table w-full grid grid-cols-1 self-start",
        gap ? `gap-${gap}` : "gap-6"
      )}
      onInput={(event) => {
        if (event.target?.type === "search") {
          setSearched(event.target.value);
        }
      }}
      data-foot={showFoot ? "" : undefined}
      data-foot-count={showFoot && !hideBottomSelected ? "" : undefined}
    >
      {!hideToolbar && (
        <>
      <span className="sr-only" role="status">
        {searchNote}
      </span>
      <div className="ek-tb-row1 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div className="ek-tb-left flex items-center gap-3">
          {customTopLeft ? (
            typeof customTopLeft === "function" ? (
              customTopLeft(table)
            ) : (
              customTopLeft
            )
          ) : (
            <BulkActions
              table={table}
              base={base}
              fetchResults={fetchResults}
              addTo={addTo}
              queryStatus={queryStatus}
              refreshCounts={refreshStatusCounts}
            />
          )}
          {topLeftExtra
            ? typeof topLeftExtra === "function"
              ? topLeftExtra(table)
              : topLeftExtra
            : null}
        </div>
        <div className="ek-tb-right flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-end">
          {customTopRight ? (
            typeof customTopRight === "function" ? (
              customTopRight(table)
            ) : (
              customTopRight
            )
          ) : (
            <Filters
              base={base}
              table={table}
              hideDateRange={hideDateRange}
              hideCategories={hideCategories}
              filterName={filterName}
              queryStatus={queryStatus}
              eventStatus={searchParams.get("event_status")}
              calStatus={calStatus}
              from={from}
              to={to}
              statusFilters={statusFilters}
              hideSearchBox={hideSearchBox}
            />
          )}
        </div>
      </div>

      {statusFiltersBelowControls ? (
        <div className="grid gap-3">
          <div className="ek-tb-row2b flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 sm:gap-0">
            {!hideBottomBar && (
              <div className="ek-tb-count text-sm text-muted-foreground">
                <TableSelectedRows table={table} compact={compact} isLoading={isLoading} />
              </div>
            )}
            {!hideBottomBar && table.getRowModel().rows?.length > 0 && (
              <div className="ek-tb-pages flex items-center gap-4 text-foreground">
                <TablePage table={table} />
                <Pagination table={table} />
              </div>
            )}
          </div>
          {!hideStatusFilters && (
            <div
                ref={statusRef}
                style={statusMask}
                className="ek-tb-status flex flex-wrap items-center text-sm gap-x-4 gap-y-2"
              >
              <StatusFilters
                statusFilters={statusFilters}
                base={base}
                data={data}
                counts={isLoading && !data?.length ? undefined : statusCounts}
              />
            </div>
          )}
        </div>
      ) : (
        <div className="ek-tb-row2 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 sm:gap-0">
          <div className="ek-tb-row2-left flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
            {!hideStatusFilters && (
              <div
                ref={statusRef}
                style={statusMask}
                className="ek-tb-status flex flex-wrap items-center text-sm gap-x-4 gap-y-2"
              >
                <StatusFilters
                  statusFilters={statusFilters}
                  base={base}
                  data={data}
                  counts={isLoading && !data?.length ? undefined : statusCounts}
                />
              </div>
            )}
            {!hideBottomBar && (
              <div className="ek-tb-count text-sm text-muted-foreground">
                <TableSelectedRows table={table} compact={compact} isLoading={isLoading} />
              </div>
            )}
          </div>
          {!hideBottomBar && table.getRowModel().rows?.length > 0 && (
            <div className="ek-tb-pages flex items-center gap-4 text-foreground">
              <TablePage table={table} />
              <Pagination table={table} />
            </div>
          )}
        </div>
      )}

        </>
      )}

      <div
        className={cn(
          "rounded-2xl bg-card text-sm text-card-foreground shadow-sm w-full overflow-visible",
          // Row tints follow the card's rounded corners at the bottom.
          "[&_tbody_tr:last-child>td:first-child]:rounded-bl-2xl [&_tbody_tr:last-child>td:last-child]:rounded-br-2xl",
          !hideTableBorder && "border",
          hideTableBorder && "rounded-none shadow-none border-none",
          tableClassName
        )}
      >
        <Table aria-label={label || undefined}>
          <TableHeader>
            {table.getHeaderGroups().map((headerGroup) => (
              <TableRow key={headerGroup.id}>
                {headerGroup.headers.map((header) => {
                  const isTitleColumn = ["title", "name", "shortcode"].includes(
                    header.id
                  );
                  return (
                    <TableHead
                      key={header.id}
                      aria-label={
                        header.id === "select" ? emptyHeaderNames.select : undefined
                      }
                      style={
                        isTitleColumn && titleColumnWidth
                          ? {
                              width: titleColumnWidth,
                              maxWidth: titleColumnWidth,
                            }
                          : undefined
                      }
                      className={cn(
                        "h-10",
                        "font-normal",
                        header.id === "select" &&
                          (tableClassName.includes("no-checkbox-padding")
                            ? "w-[36px] pl-0"
                            : "w-[50px]"),
                        [
                          "start_date",
                          "end_date",
                          "created",
                          "created_at",
                          "status",
                          "quantity",
                          "total",
                          "amount_total",
                          "calendar",
                        ].includes(header.id) && "w-[15%]",
                        ["id"].includes(header.id) && "w-[8%]",
                        [
                          "created",
                          "created_at",
                          "modified_date",
                          "count",
                        ].includes(header.id) && "text-right",
                        ["count", "modified_date"].includes(header.id) &&
                          "w-auto",
                        isTitleColumn && !titleColumnWidth && "w-[30%]"
                      )}
                    >
                      {header.isPlaceholder
                        ? null
                        : flexRender(
                            header.column.columnDef.header,
                            header.getContext()
                          )}
                      {header.id === "actions" && (
                        <span className="sr-only">
                          {emptyHeaderNames.actions}
                        </span>
                      )}
                    </TableHead>
                  );
                })}
              </TableRow>
            ))}
          </TableHeader>
          <TableBody>
            {isLoading ? (
              // Show skeleton rows during initial load
              [...Array(6)].map((_, i) => (
                <TableRow key={`skeleton-${i}`}>
                  {columns.map((col, j) => (
                    <TableCell key={`skeleton-${i}-${j}`}>
                      <div className="flex items-center">
                        <Skeleton className="h-4 w-full rounded" />
                      </div>
                    </TableCell>
                  ))}
                </TableRow>
              ))
            ) : table.getRowModel().rows?.length ? (
              table.getRowModel().rows.map((row) => (
                <TableRow
                  key={row.id}
                  data-state={row.getIsSelected() && "selected"}
                  className={cn("group", rowClassName ? rowClassName(row) : "")}
                >
                  {row.getVisibleCells().map((cell) => {
                    const isTitleCell = ["title", "name", "shortcode"].includes(
                      cell.column.id
                    );
                    const titleCellStyle =
                      isTitleCell && titleColumnWidth
                        ? {
                            width: titleColumnWidth,
                            maxWidth: titleColumnWidth,
                          }
                        : undefined;
                    return (
                      <TableCell
                        key={cell.id}
                        style={titleCellStyle}
                        className={cn(
                          cell.column.id === "select" &&
                            tableClassName.includes("no-checkbox-padding") &&
                            "pl-0 w-[36px]",
                          isTitleCell && !titleColumnWidth && "max-w-0 overflow-hidden",
                          activeId == row.original.id &&
                            cell.id.indexOf("name") >= 1 &&
                            "font-medium underline decoration-dotted",
                          cell.id.indexOf("modified") >= 1 && "text-right",
                          cell.id.indexOf("created") >= 1 && "text-right",
                          cell.column.columnDef?.meta?.cellClassName
                        )}
                      >
                        {flexRender(
                          cell.column.columnDef.cell,
                          cell.getContext()
                        )}
                      </TableCell>
                    );
                  })}
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell
                  colSpan={columns.length}
                  className="h-40 text-left sm:text-center text-muted-foreground text-sm"
                >
                  {empty}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </div>

      {!hideBottomBar && table.getRowModel().rows?.length > 0 && (
        <div className="ek-tb-foot flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 sm:gap-0">
          <div className="ek-tb-foot-count text-sm text-muted-foreground">
            {!hideBottomSelected && (
              <TableSelectedRows table={table} compact={compact} isLoading={isLoading} />
            )}
          </div>
          <div className="ek-tb-foot-right flex flex-col sm:flex-row items-start sm:items-center gap-4 sm:gap-12 text-foreground">
            <RowsPerPage table={table} />
            <div className="flex items-center gap-4">
              <TablePage table={table} />
              <Pagination table={table} />
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
