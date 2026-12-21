import { Heading } from "@/components/heading";
import { Button } from "@/components/ui/button";
import { __ } from "@wordpress/i18n";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { Link, useLocation, useParams } from "react-router-dom";

export function OrderNavBack({ order, setOrder }) {
  const { id } = useParams();
  const location = useLocation();
  const isRefundView = /\/tickets\/orders\/[^/]+\/refund$/.test(location.pathname);
  const heading = isRefundView
    ? __("Refund", "eventkoi-lite")
    : id
      ? __("Edit order", "eventkoi-lite")
      : __("Add order", "eventkoi-lite");

  return (
    <div className="ek-bar-title flex items-center gap-1 min-w-0 overflow-hidden sm:block sm:space-y-[1px] sm:overflow-visible sm:min-w-[auto]">
      {isRefundView && id ? (
        <div className="flex items-center gap-1 text-muted-foreground">
          <Button
            variant="link"
            className="p-0 h-auto text-foreground font-normal"
            asChild
          >
            <Link to={`/tickets/orders/${id}`}>{__("Edit order", "eventkoi-lite")}</Link>
          </Button>
          <ChevronRight aria-hidden="true" className="h-4 w-4" />
          <span>{__("Refund", "eventkoi-lite")}</span>
        </div>
      ) : (
        <Button
          variant="link"
          className="p-0 h-auto text-muted-foreground font-normal"
          asChild
        >
          <Link
            to="/tickets/orders"
            aria-label={__("Back to all orders", "eventkoi-lite")}
            className="min-h-[32px] min-w-[32px] justify-start sm:min-h-0 sm:min-w-0 text-foreground sm:text-muted-foreground"
          >
            <ChevronLeft className="h-5 w-5 sm:mr-2 sm:h-4 sm:w-4" aria-hidden="true" />
            <span className="hidden sm:inline">
              {__("Back to all orders", "eventkoi-lite")}
            </span>
          </Link>
        </Button>
      )}
      <Heading level={3} pageTitle className={isRefundView ? "min-w-0" : "min-w-0 sm:pl-6"}>
        {heading}
      </Heading>
    </div>
  );
}
