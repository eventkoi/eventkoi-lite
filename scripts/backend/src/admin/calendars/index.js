import { Wrapper } from "@/components/wrapper";
import { Outlet, useMatch } from "react-router-dom";

export function Calendars() {
  // Match /calendars/:id or /calendars/add
  // Both route checks run on every render: React requires the same hooks in
  // the same order each time, and skipping the second one crashed the page.
  const matchEdit = useMatch("/calendars/:id/*");
  const matchOther = useMatch("/calendars/add");
  const isEditView = matchEdit || matchOther;

  if (isEditView) {
    return <Outlet />;
  }

  return (
    <Wrapper>
      <Outlet />
    </Wrapper>
  );
}
