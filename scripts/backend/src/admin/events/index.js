import { Outlet, useMatch } from "react-router-dom";

import { Subnav } from "@/components/sub-nav";
import { Wrapper } from "@/components/wrapper";

export function Events() {
  // Match /events/:id/* or /events/add
  // Both route checks run on every render: React requires the same hooks in
  // the same order each time, and skipping the second one crashed the page.
  const matchEdit = useMatch("/events/:id/*");
  const matchOther = useMatch("/events/add");
  const isEditView = matchEdit || matchOther;

  if (isEditView) {
    return <Outlet />;
  }

  return (
    <>
      <Subnav root="events" />
      <Wrapper>
        <Outlet />
      </Wrapper>
    </>
  );
}
