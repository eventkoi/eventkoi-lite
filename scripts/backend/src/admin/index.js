import { useEffect } from "react";
import { rememberList } from "@/lib/list-address";
import { __ } from "@wordpress/i18n";
import { createRoot } from "react-dom/client";
import {
  Navigate,
  Route,
  HashRouter as Router,
  Routes,
  useLocation,
} from "react-router-dom";

import { Dashboard } from "@/admin/dashboard";
import { DashboardOverview } from "@/admin/dashboard/overview";
import { Home } from "@/admin/home";

import { Events } from "@/admin/events";
import { EventEdit } from "@/admin/events/edit";
import { EventEditInstances } from "@/admin/events/edit/instances";
import { EventEditMain } from "@/admin/events/edit/main";
import { EventEditRsvp } from "@/admin/events/edit/rsvp";
import { EventEditPriceFrom } from "@/admin/events/edit/price-from";
import { EventEditAttendees } from "@/admin/events/edit/attendees";
import { EventEditManageTickets } from "@/admin/events/edit/tickets/manage-tickets";
import { EventEditSalesHistory } from "@/admin/events/edit/tickets/sales-history";
import { EventsOverview } from "@/admin/events/overview";

import { Calendars } from "@/admin/calendars";
import { CalendarEdit } from "@/admin/calendars/edit";
import { CalendarEditEmbed } from "@/admin/calendars/edit/embed";
import { CalendarEditMain } from "@/admin/calendars/edit/main";
import { CalendarsOverview } from "@/admin/calendars/overview";

import { Tickets } from "@/admin/tickets";
import { Orders } from "@/admin/tickets/orders";
import { OrderView } from "@/admin/tickets/orders/view";
import { OrderRefundView } from "@/admin/tickets/orders/refund";

import { Settings } from "@/admin/settings";
import { SettingsFields } from "@/admin/settings/fields";
import { SettingsAttendeeFields } from "@/admin/settings/fields/attendees";
import { SettingsFieldGroups } from "@/admin/settings/fields/groups";
import { SettingsIntegrations } from "@/admin/settings/integrations";
import { SettingsOverview } from "@/admin/settings/overview";
import { SettingsEmails } from "@/admin/settings/emails";
import { SettingsPayments } from "@/admin/settings/payments";
import { SettingsImport } from "@/admin/settings/import";
import { SettingsPermissions } from "@/admin/settings/permissions";
import { SettingsSubmissions } from "@/admin/settings/submissions";
import { SettingsTaxonomies } from "@/admin/settings/taxonomies";

import { Nav } from "@/components/nav";
import { FeatureDisabled } from "@/components/empty-state/FeatureDisabled";
import { Toaster } from "@/components/ui/sonner";

import { SettingsProvider } from "@/hooks/SettingsContext";
import { useWindowDimensions } from "@/lib/use-window-dimensions";
import { useRouteFocus } from "@/lib/route-focus";

// The server renders every EventKoi admin screen under the single "Events"
// menu page, so the browser tab always reads "Events ‹ …". Capture whatever
// suffix WordPress appended (" ‹ Site — WordPress") once, then swap only the
// leading section per SPA route so the tab reflects where you actually are.
const TITLE_SUFFIX = (() => {
  const current = (typeof document !== "undefined" && document.title) || "";
  const parts = current.split(" ‹ ");
  return parts.length > 1 ? " ‹ " + parts.slice(1).join(" ‹ ") : " ‹ EventKoi";
})();

function getRouteTitle(pathname) {
  const seg = String(pathname || "/")
    .split("/")
    .filter(Boolean);
  const root = seg[0] || "dashboard";
  const isId = (v) => /^\d+$/.test(String(v || ""));

  switch (root) {
    case "dashboard":
      return __("Dashboard", "eventkoi-lite");
    case "events":
      if (isId(seg[1])) {
        if (seg[2] === "instances" && seg[3] === "edit") {
          return __("Edit instance", "eventkoi-lite");
        }
        return __("Edit event", "eventkoi-lite");
      }
      if (seg[1] === "templates") return __("Event templates", "eventkoi-lite");
      return __("Events", "eventkoi-lite");
    case "calendars":
      return isId(seg[1])
        ? __("Edit calendar", "eventkoi-lite")
        : __("Calendars", "eventkoi-lite");
    case "tickets":
      return __("Ticket sales", "eventkoi-lite");
    case "settings":
      if (seg[1] === "fields") return __("Custom fields", "eventkoi-lite");
      if (seg[1] === "taxonomies") return __("Taxonomies", "eventkoi-lite");
      if (seg[1] === "default") return __("Default settings", "eventkoi-lite");
      if (seg[1] === "submissions") return __("Frontend submissions", "eventkoi-lite");
      if (seg[1] === "emails") return __("Emails", "eventkoi-lite");
      if (seg[1] === "payments") return __("Payments", "eventkoi-lite");
      if (seg[1] === "integrations") return __("API & integrations", "eventkoi-lite");
      if (seg[1] === "import") return __("Import", "eventkoi-lite");
      if (seg[1] === "permissions") return __("User permissions", "eventkoi-lite");
      return __("Settings", "eventkoi-lite");
    default:
      return __("Events", "eventkoi-lite");
  }
}

function AdminLayout() {
  const location = useLocation();
  useRouteFocus(location.pathname);
  useEffect(() => {
    rememberList(location.pathname, location.search);
  }, [location.pathname, location.search]);
  const { width } = useWindowDimensions();
  const ticketsEnabled = !!window?.eventkoi_params?.tickets_feature_enabled;

  const isStandaloneView =
    /^\/tickets\/orders\/([0-9a-fA-F-]{36}|\d+)(\/refund)?$/.test(location.pathname) ||
    /^\/events\/\d+/.test(location.pathname) ||
    /^\/calendars\/\d+/.test(location.pathname);

  let offset = 0;
  if (width >= 960) offset = 160;
  if (width < 960 && width > 780) offset = 32;

  useEffect(() => {
    jQuery(".wp-toolbar").css({ backgroundColor: "inherit" });

    document.title = getRouteTitle(location.pathname) + TITLE_SUFFIX;

    const menu = location.pathname?.split("/")?.[1];
    jQuery("#toplevel_page_eventkoi ul.wp-submenu-wrap li").removeClass(
      "current"
    );
    jQuery(
      '#toplevel_page_eventkoi ul.wp-submenu-wrap li a[href*="eventkoi#/' +
        menu +
        '"]'
    )
      .parent()
      .addClass("current");
  }, [location]);

  return (
    <div className="w-full flex flex-col">
      <Toaster
        expand
        position="bottom-right"
        visibleToasts={2}
        toastOptions={{
          unstyled: true,
          className: "",
          style: {
            right: "1rem",
            bottom: "1rem",
          },
        }}
      />
      {!isStandaloneView && <Nav />}
      <Routes>
        <Route index element={<Home />} />

        <Route path="dashboard" element={<Dashboard />}>
          <Route index element={<DashboardOverview />} />
          <Route path="overview" element={<DashboardOverview />} />
          <Route path="*" element={<Home />} />
        </Route>

        <Route path="events" element={<Events />}>
          <Route index element={<EventsOverview />} />
          <Route path="" element={<EventsOverview />} />
          <Route path="templates" element={<Navigate to="/events" replace />} />
        </Route>
        <Route path="events/:id" element={<EventEdit />}>
          <Route path="main" element={<EventEditMain />} />
          <Route path="rsvp" element={<EventEditRsvp />} />
          <Route path="price-from" element={<EventEditPriceFrom />} />
          <Route path="instances" element={<EventEditInstances />} />
          <Route path="attendees" element={<EventEditAttendees />} />
          {ticketsEnabled ? (
            <>
              <Route path="manage-tickets" element={<EventEditManageTickets />} />
              <Route path="sales-history" element={<EventEditSalesHistory />} />
            </>
          ) : (
            <>
              <Route
                path="manage-tickets"
                element={
                  <FeatureDisabled
                    actionTo="../main"
                    actionLabel={__("Back to event", "eventkoi-lite")}
                  />
                }
              />
              <Route
                path="sales-history"
                element={
                  <FeatureDisabled
                    actionTo="../main"
                    actionLabel={__("Back to event", "eventkoi-lite")}
                  />
                }
              />
            </>
          )}
          {/* Single dates are part of Pro: an old address opens the list. */}
          <Route
            path="instances/edit/:timestamp"
            element={<Navigate to="../instances" replace />}
          />
        </Route>

        <Route path="calendars" element={<Calendars />}>
          <Route index element={<CalendarsOverview />} />
          <Route path="" element={<CalendarsOverview />} />
        </Route>
        <Route path="calendars/:id" element={<CalendarEdit />}>
          <Route path="main" element={<CalendarEditMain />} />
          <Route path="details" element={<Navigate to="../main" replace />} />
          <Route path="embed" element={<CalendarEditEmbed />} />
        </Route>

        {ticketsEnabled ? (
          <>
            <Route path="tickets" element={<Tickets />}>
              <Route index element={<Orders />} />
              <Route path="" element={<Orders />} />
              <Route path="orders" element={<Orders />} />
              <Route path="customers" element={<Navigate to="/tickets" replace />} />
              <Route path="attendees" element={<Navigate to="/tickets" replace />} />
            </Route>
            <Route path="tickets/orders/:id" element={<OrderView />} />
            <Route path="tickets/orders/:id/refund" element={<OrderRefundView />} />
          </>
        ) : (
          <>
            <Route
              path="tickets/*"
              element={<Navigate to="/events" replace />}
            />
            <Route
              path="tickets/orders/:id"
              element={<Navigate to="/events" replace />}
            />
            <Route
              path="tickets/orders/:id/refund"
              element={<Navigate to="/events" replace />}
            />
          </>
        )}

        <Route path="settings" element={<Settings />}>
          <Route index element={<SettingsOverview />} />
          <Route path="default" element={<SettingsOverview />} />
          {ticketsEnabled ? (
            <Route path="payments" element={<SettingsPayments />} />
          ) : (
            <Route
              path="payments"
              element={<Navigate to="/settings/default" replace />}
            />
          )}
          <Route path="emails" element={<SettingsEmails />} />
          <Route path="fields" element={<SettingsFields />} />
          <Route path="fields/groups" element={<SettingsFieldGroups />} />
          <Route path="fields/attendees" element={<SettingsAttendeeFields />} />
          <Route path="taxonomies" element={<SettingsTaxonomies />} />
          <Route path="submissions" element={<SettingsSubmissions />} />
          <Route path="integrations" element={<SettingsIntegrations />} />
          <Route path="import" element={<SettingsImport />} />
          <Route path="permissions" element={<SettingsPermissions />} />
        </Route>

        <Route path="*" element={<Home />} />
      </Routes>
    </div>
  );
}

const rootElement = document.getElementById("eventkoi-admin");

if (rootElement) {
  const root = createRoot(rootElement);
  root.render(
    <Router
      future={{
        v7_startTransition: true,
        v7_relativeSplatPath: true,
      }}
    >
      <SettingsProvider>
        <AdminLayout />
      </SettingsProvider>
    </Router>
  );
}
