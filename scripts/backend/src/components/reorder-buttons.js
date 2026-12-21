import { __ } from "@wordpress/i18n";
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp } from "lucide-react";
import { cn } from "@/lib/utils";

/**
 * Move buttons for lists that reorder by dragging. They show on touch and
 * narrow screens, where dragging is unreliable, in place of the drag handle.
 */
export function ReorderButtons({
  index,
  count,
  onMove,
  axis = "y",
  stacked = false,
  className,
}) {
  const vertical = axis === "y";
  const PrevIcon = vertical ? ArrowUp : ArrowLeft;
  const NextIcon = vertical ? ArrowDown : ArrowRight;
  const buttonClass = cn(
    "ek-reorder-btn relative inline-flex items-center justify-center rounded-md bg-transparent border-0 p-0 text-muted-foreground hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-30",
    stacked ? "h-5 w-7" : "h-8 w-8"
  );

  if (count < 2) return null;

  const move = (to) => (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (to < 0 || to >= count) return;
    onMove(index, to);
  };

  return (
    <span
      className={cn(
        "ek-reorder-buttons shrink-0 items-center",
        stacked ? "flex-col" : "flex-row gap-1",
        className
      )}
    >
      <button
        type="button"
        className={buttonClass}
        disabled={index <= 0}
        onClick={move(index - 1)}
        aria-label={vertical ? __("Move up", "eventkoi-lite") : __("Move left", "eventkoi-lite")}
      >
        <PrevIcon className="h-4 w-4" aria-hidden="true" />
      </button>
      <button
        type="button"
        className={buttonClass}
        disabled={index >= count - 1}
        onClick={move(index + 1)}
        aria-label={vertical ? __("Move down", "eventkoi-lite") : __("Move right", "eventkoi-lite")}
      >
        <NextIcon className="h-4 w-4" aria-hidden="true" />
      </button>
    </span>
  );
}
