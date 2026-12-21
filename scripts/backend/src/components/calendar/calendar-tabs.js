import { CollapsibleSideNav } from "@/components/collapsible-side-nav";
import { __ } from "@wordpress/i18n";
import { Link } from "react-router-dom";

const tabs = [
  { name: "main", title: "Main" },
  { name: "embed", title: "Embed" },
];

export function CalendarTabs({ calendar, setCalendar, location }) {
  var parent = location.pathname?.split("/");
  var view = parent[3];

  const active =
    "font-medium px-3 py-3 rounded-lg text-foreground bg-foreground/5";

  const current = tabs.find((item) => (view ? view === item.name : item.name === "main"));

  return (
    <CollapsibleSideNav
      currentLabel={current?.title || "Main"}
      label={__("Calendar menu", "eventkoi-lite")}
    >
    <nav
      aria-label={__("Calendar menu", "eventkoi-lite")}
      className="grid gap-1 text-sm text-muted-foreground"
    >
      {tabs.map(function (item, i) {
        let activeTabClass = "font-medium px-3 py-3 rounded-lg";
        if (parent && view && view === item.name) {
          activeTabClass = active;
        }
        if (parent && !view && item.name === "main") {
          activeTabClass = active;
        }
        return (
          <Link
            key={`setting-tab-${i}`}
            to={item.name}
            className={activeTabClass}
          >
            {item.title}
          </Link>
        );
      })}
    </nav>
    </CollapsibleSideNav>
  );
}
