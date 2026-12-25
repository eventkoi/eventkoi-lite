import { Outlet, useMatch } from "react-router-dom";

import { Subnav } from "@/components/sub-nav";
import { Wrapper } from "@/components/wrapper";

export function Tickets() {
  // Match standalone ticket order routes.
  const viewMatch = useMatch("/tickets/orders/:id");
  const addMatch = useMatch("/tickets/orders/add");
  const refundMatch = useMatch("/tickets/orders/:id/refund");
  const isStandaloneOrder = viewMatch || addMatch || refundMatch;

  if (isStandaloneOrder) {
    return <Outlet />;
  }

  return (
    <>
      <Subnav root="tickets" />
      <Wrapper>
        <Outlet />
      </Wrapper>
    </>
  );
}
