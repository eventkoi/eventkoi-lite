import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { __ } from "@wordpress/i18n";

export function TodayButton({ calendarApi, setCurrentDate, isTodayInRange }) {
  const handleToday = () => {
    // No FullCalendar in list view: move the shared current date instead. The
    // flag tells the list to go back to upcoming events, because the current
    // month would start with days that are already over.
    if (!calendarApi) {
      setCurrentDate?.(new Date(), { today: true });
      return;
    }
    calendarApi.today();
    setCurrentDate(calendarApi.getDate(), { today: true });
  };

  return (
    <Button
      variant="outline"
      className={cn(
        "eventkoi-calendar-today border-solid border-border box-border font-normal shadow-none cursor-pointer shrink-0",
        "rounded disabled:opacity-100 disabled:bg-background disabled:text-muted-foreground/50 text-foreground"
      )}
      disabled={isTodayInRange}
      onClick={handleToday}
      aria-label={__("Jump to today", "eventkoi-lite")}
      title={__("Jump to today", "eventkoi-lite")}
    >
      {__("Today", "eventkoi-lite")}
    </Button>
  );
}
