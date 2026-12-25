import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { __ } from "@wordpress/i18n";
import { ArrowDown, ArrowUp } from "lucide-react";

// These columns hold right-aligned values. Their arrow goes before the title,
// so the title itself lines up with the values.
const RIGHT_ALIGNED = ["count", "created", "created_at", "modified_date", "updated_at"];

export function SortButton({ title, column }) {
  const sortState = column.getIsSorted();
  const isSorted = sortState === "asc" || sortState === "desc";

  return (
    <Button
      variant="ghost"
      className={cn(
        "group gap-1 p-0 hover:bg-[transparent] font-normal",
        RIGHT_ALIGNED.includes(column.id) && "flex-row-reverse"
      )}
      onClick={() => column.toggleSorting(sortState === "asc")}
      aria-label={`${title}, ${sortState === "asc" ? __("sorted ascending", "eventkoi-lite") : sortState === "desc" ? __("sorted descending", "eventkoi-lite") : __("not sorted", "eventkoi-lite")}`}
    >
      {title}
      {sortState === "asc" && <ArrowUp className="h-3.5 w-3.5" aria-hidden="true" />}
      {sortState === "desc" && <ArrowDown className="h-3.5 w-3.5" aria-hidden="true" />}
      {!isSorted && (
        <ArrowUp className="h-3.5 w-3.5 opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true" />
      )}
    </Button>
  );
}
