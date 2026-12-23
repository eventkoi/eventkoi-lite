import { __, sprintf } from "@wordpress/i18n";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

import { Panel } from "@/components/panel";
import { cleanSlug, slugifyWhileTyping } from "@/lib/slug";

export function CalendarSlug({ calendar, setCalendar }) {
  const slugPath = calendar.slug ? calendar.slug : cleanSlug(calendar.name);

  return (
    <Panel className="p-0">
      <Label htmlFor="slug">{__("Slug", "eventkoi-lite")}</Label>
      <Input
        type="text"
        id={"slug"}
        value={slugPath}
        placeholder={__("my-calendar", "eventkoi-lite")}
        className="max-w-[422px]"
        onChange={(e) => {
          setCalendar((prevState) => ({
            ...prevState,
            slug: slugifyWhileTyping(e.target.value),
          }));
        }}
        onBlur={() => {
          setCalendar((prevState) => {
            const slug = prevState?.slug;
            if (!slug || cleanSlug(slug) === slug) {
              return prevState;
            }
            return { ...prevState, slug: cleanSlug(slug) };
          });
        }}
      />
      <div className="text-muted-foreground">
        {__("Define the URL of your calendar", "eventkoi-lite")}
        <br />
        <>
          {sprintf(
            /* translators: 1: calendar base URL, 2: calendar slug */
            __("(e.g. %1$s%2$s)", "eventkoi-lite"),
            eventkoi_params.default_cal_url,
            slugPath || "my-calendar",
          )}
        </>
      </div>
    </Panel>
  );
}
