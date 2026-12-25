import { Heading } from "@/components/heading";
import { Button } from "@/components/ui/button";
import { __ } from "@wordpress/i18n";
import { ChevronLeft } from "lucide-react";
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

  const backToOrder = isRefundView && id;
  const backTo = backToOrder ? `/tickets/orders/${id}` : "/tickets/orders";
  const backLabel = backToOrder
    ? __("Back to order", "eventkoi-lite")
    : __("Back to all orders", "eventkoi-lite");

  return (
    <div className="ek-bar-title flex items-center gap-1 min-w-0 overflow-hidden sm:block sm:space-y-[1px] sm:overflow-visible sm:min-w-[auto]">
      <Button
        variant="link"
        className="p-0 h-auto text-muted-foreground font-normal"
        asChild
      >
        <Link
          to={backTo}
          aria-label={backLabel}
          className="min-h-[32px] min-w-[32px] justify-start sm:min-h-0 sm:min-w-0 text-foreground sm:text-muted-foreground"
        >
          <ChevronLeft className="h-5 w-5 sm:mr-2 sm:h-4 sm:w-4" aria-hidden="true" />
          <span className="hidden sm:inline">{backLabel}</span>
        </Link>
      </Button>
      <Heading level={3} pageTitle className="min-w-0 sm:pl-6">
        {heading}
      </Heading>
    </div>
  );
}
