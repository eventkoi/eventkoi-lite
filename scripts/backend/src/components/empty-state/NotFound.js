import { Button } from "@/components/ui/button";
import { Wrapper } from "@/components/wrapper";
import { __, sprintf } from "@wordpress/i18n";
import { AlertCircle } from "lucide-react";
import { useNavigate } from "react-router-dom";

/**
 * A generic "Not Found" UI for orders, events, calendars, etc.
 *
 * @param {string} type - Entity type (e.g., "order", "event", "calendar").
 * @param {string} title - Optional custom title.
 * @param {string} message - Optional custom message.
 * @param {string} actionTo - Optional custom fallback path.
 * @param {string} actionLabel - Optional button label.
 */
export function NotFound({
  type = "order",
  title,
  message,
  actionTo,
  actionLabel,
}) {
  const navigate = useNavigate();

  const entityLabel =
    {
      order: __("Order", "eventkoi-lite"),
      event: __("Event", "eventkoi-lite"),
      calendar: __("Calendar", "eventkoi-lite"),
      ticket: __("Ticket", "eventkoi-lite"),
      item: __("Item", "eventkoi-lite"),
    }[type] || __("Item", "eventkoi-lite");

  const fallbackPath =
    {
      order: "/tickets/orders",
      event: "/events",
      calendar: "/calendars",
      ticket: "/tickets",
      item: "/",
    }[type] || "/";

  return (
    <Wrapper>
      <div className="flex flex-col items-center justify-center text-center py-24 max-w-md mx-auto">
        <div className="mb-4 rounded-full bg-red-100 text-red-600 p-4">
          <AlertCircle aria-hidden="true" className="w-8 h-8" />
        </div>
        <h2 className="text-xl font-semibold mb-2 text-foreground">
          {title || sprintf(__("%s not found", "eventkoi-lite"), entityLabel)}
        </h2>
        <p className="text-muted-foreground text-sm mb-6">
          {message ||
            sprintf(
              __(
                "This %s may have been deleted, or the link you followed is invalid.",
                "eventkoi-lite"
              ),
              entityLabel.toLowerCase()
            )}
        </p>
        <Button
          onClick={() => navigate(actionTo || fallbackPath)}
          variant="default"
        >
          {actionLabel || sprintf(__("Back to all %s", "eventkoi-lite"), `${type}s`)}
        </Button>
      </div>
    </Wrapper>
  );
}
