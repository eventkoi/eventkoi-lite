import { cn } from "@/lib/utils";

import { Logo } from "@/components/logo";
import { OrderNavBack } from "@/components/order/order-nav-back";
import { ConfirmDialog } from "@/components/confirm-dialog";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { callLocalApi } from "@/lib/remote";
import { BaseToast, showStaticToast, showToastError } from "@/lib/toast";
import { __, sprintf } from "@wordpress/i18n";
import { ChevronDown, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";

export function OrderHeader({ loading, setLoading, order, setOrder }) {
  const location = useLocation();
  const navigate = useNavigate();
  const isRefundView = /\/tickets\/orders\/[^/]+\/refund$/.test(location.pathname);
  const paymentIntentId = order?.stripe_payment_intent_id || "";
  const orderStatus = String(order?.status || order?.payment_status || "").toLowerCase();
  const isCompletedOrder =
    orderStatus === "complete" ||
    orderStatus === "completed" ||
    orderStatus === "succeeded";
  const isArchived = order?.is_archived === true;
  const [confirmArchiveOpen, setConfirmArchiveOpen] = useState(false);

  const [isResending, setIsResending] = useState(false);
  const resendingRef = useRef(false);

  const handleResendReceipt = async () => {
    // The state arrives one render late for a double click.
    if (resendingRef.current) {
      return;
    }

    if (!order?.id) {
      showToastError(__("Cannot resend confirmation for this order.", "eventkoi-lite"));
      return;
    }

    resendingRef.current = true;
    setIsResending(true);

    const toastId = `resend-receipt-${order.id}`;

    toast.custom(
      () => (
        <div className="flex items-center justify-between gap-4 rounded-md p-3 text-sm font-medium w-[280px] shadow-lg bg-neutral-900 text-white border border-neutral-800">
          <div className="flex min-w-0 items-center gap-2">
            <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin shrink-0" />
            <span className="truncate">
              {__("Sending ticket confirmation...", "eventkoi-lite")}
            </span>
          </div>
        </div>
      ),
      { id: toastId, duration: Infinity }
    );

    try {
      await callLocalApi("tickets/orders/resend-confirmation", {
        method: "POST",
        data: {
          order_id: order.id,
        },
      });

      setOrder?.((prev) => prev);
      toast.custom(() => (
        <BaseToast
          message={__("Ticket confirmation sent.", "eventkoi-lite")}
          variant="default"
        />
      ), {
        id: toastId,
        duration: 3000,
      });
    } catch (error) {
      toast.custom(() => (
        <BaseToast
          message={__("Failed to resend confirmation.", "eventkoi-lite")}
          variant="default"
        />
      ), {
        id: toastId,
        duration: 4000,
      });
    } finally {
      resendingRef.current = false;
      setIsResending(false);
    }
  };

  const handleRefund = () => {
    if (!order?.id) {
      showToastError(__("Cannot open refund flow for this order.", "eventkoi-lite"));
      return;
    }

    navigate(`/tickets/orders/${encodeURIComponent(order.id)}/refund`);
  };

  const handleArchiveToggle = async () => {
    if (!order?.id) {
      return;
    }

    const mode = isArchived ? "unarchive" : "archive";

    try {
      setLoading?.(true);
      await callLocalApi("tickets/orders/archive", {
        method: "POST",
        data: {
          order_id: order.id,
          mode,
        },
      });

      if (mode === "archive") {
        showStaticToast(__("Order archived.", "eventkoi-lite"));
        navigate("/tickets/orders");
      } else {
        setOrder?.({ ...order, is_archived: false });
        showStaticToast(__("Order unarchived.", "eventkoi-lite"));
      }
    } catch (error) {
      showToastError(
        isArchived
          ? __("Failed to unarchive order.", "eventkoi-lite")
          : __("Failed to archive order.", "eventkoi-lite")
      );
    } finally {
      setLoading?.(false);
    }
  };

  return (
    <header role="none"
      style={{ top: "var(--wp-admin--admin-bar--height, 32px)" }}
      className={cn(
        "flex flex-wrap text-sm items-center border-b gap-x-6 gap-y-2 px-4 py-3 sm:px-8",
        "sticky z-10 bg-muted min-h-20 shadow-sm border-b"
      )}
    >
      <Logo />
      <OrderNavBack order={order} setOrder={setOrder} />
      <div className="flex w-full min-w-0 flex-wrap justify-end items-center gap-x-6 gap-y-2 sm:w-auto sm:flex-1">
        {!isRefundView ? (
          <>
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button
              variant="link"
              className="gap-2 font-normal text-foreground"
              disabled={!order?.id || loading}
            >
              {__("More actions", "eventkoi-lite")}
              <ChevronDown aria-hidden="true" className="h-4 w-4 opacity-70" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" className="w-44 z-50">
            {/* On phones the receipt and refund buttons live here, so the bar
                stays one row. */}
            {isCompletedOrder ? (
              <>
                <DropdownMenuItem
                  className="sm:hidden"
                  onClick={handleResendReceipt}
                  disabled={!order?.id || loading || isResending}
                >
                  {__("Resend receipt", "eventkoi-lite")}
                </DropdownMenuItem>
                <DropdownMenuItem
                  className="sm:hidden"
                  onClick={handleRefund}
                  disabled={!paymentIntentId || loading}
                >
                  {__("Refund", "eventkoi-lite")}
                </DropdownMenuItem>
              </>
            ) : null}
            <DropdownMenuItem onClick={() => setConfirmArchiveOpen(true)}>
              {isArchived ? __("Unarchive", "eventkoi-lite") : __("Archive", "eventkoi-lite")}
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>

        {isCompletedOrder ? (
          <>
            <Button
              variant="link"
              className="hidden sm:inline-flex font-normal text-foreground"
              onClick={handleResendReceipt}
              disabled={!order?.id || loading || isResending}
            >
              {__("Resend receipt", "eventkoi-lite")}
            </Button>

            <Button
              variant="link"
              className="hidden sm:inline-flex font-normal text-foreground"
              onClick={handleRefund}
              disabled={!paymentIntentId || loading}
            >
              {__("Refund", "eventkoi-lite")}
            </Button>
          </>
        ) : null}
          </>
        ) : null}
      </div>
      <ConfirmDialog
        open={confirmArchiveOpen}
        onOpenChange={setConfirmArchiveOpen}
        icon="archive"
        title={
          isArchived
            ? __("Unarchive order?", "eventkoi-lite")
            : __("Archive order?", "eventkoi-lite")
        }
        description={
          isArchived
            ? __("This will restore this order back to your order lists.", "eventkoi-lite")
            : __("This order will be hidden from your order lists. Financial records remain unchanged.", "eventkoi-lite")
        }
        confirmLabel={isArchived ? __("Unarchive", "eventkoi-lite") : __("Archive", "eventkoi-lite")}
        onConfirm={() => {
          setConfirmArchiveOpen(false);
          handleArchiveToggle();
        }}
      />
    </header>
  );
}
