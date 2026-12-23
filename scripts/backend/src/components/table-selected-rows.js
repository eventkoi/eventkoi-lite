import { Skeleton } from "@/components/ui/skeleton";
import { __, sprintf } from "@wordpress/i18n";

export function TableSelectedRows(props) {
  const { table, totalCountOverride, isLoading } = props;
  const formatNumber = (value) => Number(value || 0).toLocaleString();

  // Expanded sub rows (guests under an RSVP) are not rows of their own here.
  const topLevel = (rows) => rows.filter((row) => !row.depth).length;
  const selectedCount = topLevel(table.getFilteredSelectedRowModel().rows);
  const visibleCount = topLevel(table.getRowModel().rows);
  const totalCount =
    typeof totalCountOverride === "number"
      ? totalCountOverride
      : table.getFilteredRowModel().rows.length;
  const selectedCountLabel = formatNumber(selectedCount);
  const visibleCountLabel = formatNumber(visibleCount);
  const totalCountLabel = formatNumber(totalCount);

  if (isLoading) return <Skeleton className="h-4 w-40 rounded" />;
  if (!totalCount) return <>{__("0 results", "eventkoi-lite")}</>;

  const message = sprintf(
    __(
      /* translators: 1: number of selected rows, 2: number of visible rows, 3: total rows */
      "%1$s out of %2$s selected · %3$s total",
      "eventkoi-lite"
    ),
    selectedCountLabel,
    visibleCountLabel,
    totalCountLabel
  );

  return <>{message}</>;
}
