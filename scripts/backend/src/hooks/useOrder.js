import { callLocalApi } from "@/lib/remote";
import { isMissingError } from "@/lib/is-missing-error";
import { normalizeOrder } from "@/lib/orders";
import { useEffect, useState } from "react";

export function useOrder(id) {
  const [order, setOrder] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  useEffect(() => {
    async function fetchOrder() {
      setLoading(true);
      setError(null);
      try {
        const response = await callLocalApi(`tickets/orders/get?id=${encodeURIComponent(id)}`);
        setOrder(normalizeOrder(response));
      } catch (err) {
        console.error("Failed to fetch order:", err);
        setError(isMissingError(err) ? "missing" : "failed");
        setOrder(null);
      } finally {
        setLoading(false);
      }
    }

    if (id) {
      fetchOrder();
    }
  }, [id]);

  return { order, setOrder, loading, setLoading, error };
}
