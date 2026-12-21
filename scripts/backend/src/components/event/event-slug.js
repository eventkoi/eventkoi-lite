import { Panel } from "@/components/panel";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { cleanSlug, slugifyWhileTyping } from "@/lib/slug";
import { __ } from "@wordpress/i18n";
import { useState } from "react";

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

/**
 * The event's web address as one quiet line under the title, with the slug
 * editable in place. Same slug rules as EventSlug.
 */
export function EventPermalink() {
  const { event, setEvent, settings } = useEventEditContext();
  const [editing, setEditing] = useState(false);
  const titleSlug = cleanSlug(event?.title);
  const slugPath = event?.slug ? event.slug : titleSlug;
  const permalinkBase = trimSlash(
    settings?.permalinks?.event_rewrite_slug ||
      settings?.permalinks?.event_base ||
      "event"
  );
  const siteUrl = trimSlash(eventkoi_params?.site_url || "");
  const base = `${siteUrl}/${permalinkBase}/`;

  const finish = () => {
    setEditing(false);
    setEvent((prevState) => {
      const slug = prevState?.slug;
      if (!slug || cleanSlug(slug) === slug) {
        return prevState;
      }
      return { ...prevState, slug: cleanSlug(slug) };
    });
  };

  return (
    <div className="flex flex-wrap items-center gap-x-2 gap-y-2 text-sm text-muted-foreground min-w-0">
      {editing ? (
        <>
          <span className="break-all">{base}</span>
          <Input
            type="text"
            id="event-slug"
            aria-label={__("Slug", "eventkoi-lite")}
            value={slugPath}
            placeholder={__("event-name", "eventkoi-lite")}
            className="h-8 min-w-[180px] max-w-[360px] flex-1"
            autoFocus
            onChange={(e) =>
              setEvent((prevState) => ({
                ...prevState,
                slug: slugifyWhileTyping(e.target.value),
              }))
            }
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                e.preventDefault();
                finish();
              }
            }}
          />
          <Button
            type="button"
            variant="secondary"
            size="sm"
            className="h-8"
            onClick={finish}
          >
            {__("Done", "eventkoi-lite")}
          </Button>
        </>
      ) : (
        <>
          <span className="break-all">
            {base}
            <span className="text-foreground">{slugPath || "event-name"}</span>/
          </span>
          <Button
            type="button"
            variant="link"
            size="sm"
            className="h-auto p-0 text-foreground underline underline-offset-2"
            onClick={() => setEditing(true)}
            aria-label={__("Edit slug", "eventkoi-lite")}
          >
            {__("Edit", "eventkoi-lite")}
          </Button>
        </>
      )}
    </div>
  );
}
