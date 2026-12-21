import { ProBadge } from "@/components/pro-badge";
import { CollapsibleSideNav } from "@/components/collapsible-side-nav";
import { SideTabs } from "@/components/ui/side-tabs";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { __ } from "@wordpress/i18n";
import { useLocation } from "react-router-dom";

/**
 * EventTabs navigation component.
 *
 * Uses context to determine if the event is recurring.
 *
 * @return {JSX.Element|null} Navigation tabs.
 */
export function EventTabs() {
  const { event } = useEventEditContext();
  const location = useLocation();

  const isEditingInstance = location.pathname.includes("/instances/edit/");
  if (isEditingInstance) {
    return null;
  }

  const segments = location.pathname.split("/");
  let activeView = segments[3] || "main"; // Fallback to 'main'.

  // Handle redirect: if on /tickets, treat as /manage-tickets for active state
  if (activeView === "tickets") {
    activeView = "manage-tickets";
  }

  const attendanceMode = event?.attendance_mode || 'none';

  const rsvpChildTabs = {
    rsvp: [
      { key: "attendees", label: __("Attendees", "eventkoi-lite"), to: "attendees" },
    ],
  };

  const ticketsChildTabs = {
    tickets: [
      { key: "manage-tickets", label: __("Add tickets", "eventkoi-lite"), to: "manage-tickets" },
      { key: "attendees", label: __("Attendees", "eventkoi-lite"), to: "attendees" },
      { key: "sales-history", label: __("Sales history", "eventkoi-lite"), to: "sales-history" },
    ],
  };

  const tabs = [
    { name: "main", title: __("Main", "eventkoi-lite") },
    ...(event?.date_type === "recurring"
      ? [{ name: "instances", title: __("Recurring instances", "eventkoi-lite") }]
      : []),
    ...(attendanceMode === 'rsvp'
      ? [{
          name: "rsvp",
          title: __("RSVP", "eventkoi-lite"),
          children: rsvpChildTabs.rsvp,
        }]
      : attendanceMode === 'price_from'
      ? [{
          name: "price-from",
          title: __("Price from", "eventkoi-lite"),
        }]
      : attendanceMode === 'tickets'
      ? [{
          name: "manage-tickets",
          title: __("Tickets", "eventkoi-lite"),
          children: ticketsChildTabs.tickets,
        }]
      : [] // No attendance tabs when mode is 'none'
    ),
  ];

  const items = tabs.map( ( tab ) => ({
    key: tab.name,
    to: tab.name,
    label: tab.title,
    disabled: tab.disabled,
    children: tab.children,
  }) );

  const activeItem = items.find((item) =>
    activeView === item.key ||
    (item.key === "rsvp" && activeView === "attendees") ||
    (item.key === "manage-tickets" && ["manage-tickets", "attendees", "sales-history"].includes(activeView))
  );
  const activeChild = (activeItem?.children || []).find((child) => child.key === activeView);
  const textOf = (label) => (typeof label === "string" ? label : "");
  const currentLabel = [textOf(activeItem?.label), textOf(activeChild?.label)].filter(Boolean).join(" › ");

  return (
    <CollapsibleSideNav
      currentLabel={currentLabel || __("Main", "eventkoi-lite")}
      label={__("Event menu", "eventkoi-lite")}
      className="md:sticky md:top-[120px] self-start"
    >
    <nav
      aria-label={__("Event menu", "eventkoi-lite")}
      className="grid gap-2 text-sm text-muted-foreground"
    >
      {items.map((item) => {
        const isActiveView = activeView === item.key ||
          (item.key === "rsvp" && activeView === "attendees") ||
          (item.key === "manage-tickets" && ["manage-tickets", "attendees", "sales-history"].includes(activeView));

        const showChildren = (item.key === "rsvp" && attendanceMode === 'rsvp' && (activeView === "rsvp" || activeView === "attendees")) ||
          (item.key === "manage-tickets" && attendanceMode === 'tickets' && ["manage-tickets", "attendees", "sales-history"].includes(activeView));

        const childItems = showChildren ? item.children || [] : [];

        return (
          <div key={item.key} className="grid gap-1">
            <SideTabs
              items={[{
                key: item.key,
                to: `./${item.to}`,
                label: item.key === "instances" ? (
                  <span className="inline-flex items-center gap-2">
                    {item.label}
                    <ProBadge className="ml-0" />
                  </span>
                ) : item.label,
                disabled: item.disabled,
              }]}
              isActive={(tabItem) => isActiveView}
              as="div"
            />
            {showChildren && childItems.length > 0 && (
              <SideTabs
                items={childItems.map(child => ({
                  ...child,
                  to: `./${child.to}`
                }))}
                isActive={(childItem) => activeView === childItem.key}
                className="grid gap-1 ml-4 mb-1"
                as="div"
              />
            )}
          </div>
        );
      })}
    </nav>
    </CollapsibleSideNav>
  );
}
