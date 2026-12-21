import { MoveRight } from "lucide-react";
import { useLayoutEffect, useRef, useState } from "react";
import { cn } from "@/lib/utils";

const ARROW_WIDTH = 24;

/**
 * The arrow between a start and an end field. It hides when the end field
 * has to drop to the next line, so it never points at nothing on narrow
 * screens. Only the fields before it are measured, so hiding it cannot
 * change the answer.
 */
export function RangeArrow({ className }) {
  const ref = useRef(null);
  const [fits, setFits] = useState(true);

  useLayoutEffect(() => {
    const arrow = ref.current;
    const row = arrow?.parentElement;
    if (!row || typeof ResizeObserver === "undefined") return undefined;

    const measure = () => {
      const prev = arrow.previousElementSibling;
      const next = arrow.nextElementSibling;
      if (!prev || !next) return;
      const style = getComputedStyle(row);
      const gap = parseFloat(style.columnGap) || 0;
      const rowBox = row.getBoundingClientRect();
      const contentLeft = rowBox.left + (parseFloat(style.paddingLeft) || 0);
      const contentWidth =
        row.clientWidth -
        (parseFloat(style.paddingLeft) || 0) -
        (parseFloat(style.paddingRight) || 0);
      const used = prev.getBoundingClientRect().right - contentLeft;
      const needed =
        used + gap + ARROW_WIDTH + gap + next.getBoundingClientRect().width;
      setFits(needed <= contentWidth + 0.5);
    };

    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(row);
    return () => observer.disconnect();
  }, []);

  return (
    <MoveRight
      ref={ref}
      aria-hidden="true"
      className={cn(className, !fits && "hidden")}
      strokeWidth={1.5}
    />
  );
}
