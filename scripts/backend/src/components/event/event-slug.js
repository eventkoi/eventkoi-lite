import { Panel } from "@/components/panel";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { cleanSlug, slugifyWhileTyping } from "@/lib/slug";
import { __ } from "@wordpress/i18n";

const trimSlash = (value) => String(value || "").replace(/^\/+|\/+$/g, "");

export function EventSlug() {
  const { event, setEvent, settings } = useEventEditContext();
  const titleSlug = cleanSlug(event?.title);
  const slugPath = event?.slug ? event.slug : titleSlug;
  const permalinkBase = trimSlash(
    settings?.permalinks?.event_rewrite_slug ||
      settings?.permalinks?.event_base ||
      "event"
  );
  const siteUrl = trimSlash(eventkoi_params?.site_url || "");
  const exampleUrl = `${siteUrl}/${permalinkBase}/${slugPath || "event-name"}/`;

  return (
    <Panel className="p-0">
      <Label htmlFor="event-slug">{__("Slug", "eventkoi-lite")}</Label>
      <Input
        type="text"
        id="event-slug"
        value={slugPath}
        placeholder={__("event-name", "eventkoi-lite")}
        className="w-full"
        onChange={(e) => {
          // Keep a hyphen typed at the end; it is trimmed on blur instead.
          setEvent((prevState) => ({
            ...prevState,
            slug: slugifyWhileTyping(e.target.value),
          }));
        }}
        onBlur={() => {
          setEvent((prevState) => {
            const slug = prevState?.slug;
            if (!slug || cleanSlug(slug) === slug) {
              return prevState;
            }
            return { ...prevState, slug: cleanSlug(slug) };
          });
        }}
      />
      <div className="text-muted-foreground break-words">
        {exampleUrl}
      </div>
    </Panel>
  );
}
