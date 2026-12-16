import { Box } from "@/components/box";
import { Heading } from "@/components/heading";
import { Button } from "@/components/ui/button";
import { showToast, showToastError } from "@/lib/toast";
import { __ } from "@wordpress/i18n";
import { useEffect, useRef, useState } from "react";

// The editor's sticky header, which a pop-up must not sit under.
const headerBottom = () =>
  document.querySelector("header.sticky")?.getBoundingClientRect().bottom || 0;

// Renders the calendar's real WordPress edit screen, stripped down to the
// fields other plugins add there (ACF, Pods, Yoast, ...). It uses the same
// messages as the event panel. The calendar's own name, slug and description
// are never saved from here; the server drops them from this form.
export function CalendarFieldsEmbed({ calendar, registerBeforeSave }) {
  const iframeRef = useRef(null);
  const [height, setHeight] = useState(320);
  const [boxCount, setBoxCount] = useState(null);
  const [dirty, setDirty] = useState(false);
  const [saving, setSaving] = useState(false);
  // While a pop-up (media library, link dialog, SEO editor) is open inside
  // the frame, the frame is sized to the screen so the pop-up fits in view.
  const [modal, setModal] = useState(false);
  const [modalHeight, setModalHeight] = useState(0);
  // Set while the calendar's own Save waits on this panel to finish.
  const flushRef = useRef(null);

  const baseUrl = calendar?.id ? calendar?.native_edit_url || "" : "";
  const hasFields = calendar?.has_plugin_fields === true;
  const src =
    baseUrl && hasFields
      ? baseUrl + (baseUrl.includes("?") ? "&" : "?") + "ek_embed=1"
      : "";

  useEffect(() => {
    if (!src) return undefined;

    const onMessage = (e) => {
      if (e.origin !== window.location.origin) return;
      if (e.source !== iframeRef.current?.contentWindow) return;
      const data = e.data;
      if (!data || !data.eventkoiMetaboxEmbed) return;

      if (data.type === "height") {
        const next = Math.max(120, Math.min(6000, Number(data.height) || 0));
        if (next) {
          setHeight((prev) => (Math.abs(prev - next) > 2 ? next : prev));
        }
        if (typeof data.boxes === "number") {
          setBoxCount(data.boxes);
        }
        return;
      }

      if (data.type === "dirty") {
        setDirty(true);
        return;
      }

      if (data.type === "modal") {
        setModal(!!data.open);
        return;
      }

      if (data.type === "loaded") {
        setSaving(false);
        if (data.saved) {
          setDirty(false);
          if (flushRef.current) {
            flushRef.current();
          } else {
            showToast({ message: __("Plugin fields updated.", "eventkoi-lite") });
          }
        } else if (flushRef.current) {
          flushRef.current();
        }
        return;
      }

      if (data.type === "blocked") {
        setSaving(false);
        showToastError(
          data.validation
            ? __("Some plugin fields need fixing before saving.", "eventkoi-lite")
            : __("The plugin fields could not be saved.", "eventkoi-lite")
        );
        if (flushRef.current) {
          flushRef.current();
        }
      }
    };

    window.addEventListener("message", onMessage);
    return () => window.removeEventListener("message", onMessage);
  }, [src]);

  // A pop-up is fixed to the frame, which is as tall as all the fields, so
  // most of it would sit off screen. Bring the frame up under the header,
  // fit it to the screen and hold the page still until the pop-up closes.
  useEffect(() => {
    const frame = iframeRef.current;
    if (!modal || !frame) return undefined;

    const savedY = window.scrollY;
    const root = document.documentElement;
    const savedOverflow = root.style.overflow;

    setModalHeight(Math.max(320, window.innerHeight - headerBottom()));
    root.style.overflow = "hidden";

    return () => {
      root.style.overflow = savedOverflow;
      setModalHeight(0);
      // Let the frame grow back before returning to where the person was.
      window.requestAnimationFrame(() => window.scrollTo(0, savedY));
    };
  }, [modal]);

  useEffect(() => {
    const frame = iframeRef.current;
    if (!modal || !modalHeight || !frame) return;

    const top = headerBottom();
    window.scrollBy(0, frame.getBoundingClientRect().top - top);

    // Near the end of the page the scroll can stop short, leaving the frame
    // lower down, so fit it to whatever is left of the screen.
    const left = Math.max(320, window.innerHeight - frame.getBoundingClientRect().top);
    if (Math.abs(left - modalHeight) > 2) {
      setModalHeight(left);
    }
  }, [modal, modalHeight]);

  // Edits live in the embedded form until it is saved.
  useEffect(() => {
    if (!dirty) return undefined;

    const onBeforeUnload = (e) => {
      e.preventDefault();
      e.returnValue = "";
    };

    window.addEventListener("beforeunload", onBeforeUnload);
    return () => window.removeEventListener("beforeunload", onBeforeUnload);
  }, [dirty]);

  // Switching tabs unmounts the panel without a beforeunload.
  useEffect(() => {
    if (!dirty) return undefined;

    const onLinkCapture = (e) => {
      const link = e.target?.closest?.("a[href]");
      if (!link) return;

      const href = link.getAttribute("href") || "";
      const hashAt = href.indexOf("#/");
      if (hashAt < 0) return;
      if (href.slice(hashAt) === window.location.hash) return;

      const leave = window.confirm(
        __(
          "The plugin fields have unsaved changes. Leave this tab and lose them?",
          "eventkoi-lite"
        )
      );
      if (!leave) {
        e.preventDefault();
        e.stopPropagation();
      }
    };

    document.addEventListener("click", onLinkCapture, true);
    return () => document.removeEventListener("click", onLinkCapture, true);
  }, [dirty]);

  const postSubmit = () => {
    setSaving(true);
    iframeRef.current?.contentWindow?.postMessage(
      { eventkoiMetaboxEmbed: true, type: "submit" },
      window.location.origin
    );
  };

  // The calendar's Save saves this panel first, so one click covers both.
  useEffect(() => {
    if (typeof registerBeforeSave !== "function") return undefined;

    return registerBeforeSave(() => {
      if (!dirty || !iframeRef.current) {
        return Promise.resolve();
      }

      return new Promise((resolve) => {
        const timer = setTimeout(() => {
          flushRef.current = null;
          resolve();
        }, 10000);

        flushRef.current = () => {
          clearTimeout(timer);
          flushRef.current = null;
          resolve();
        };

        postSubmit();
      });
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [registerBeforeSave, dirty]);

  // A calendar that is not saved yet has no WordPress screen to show, so say
  // what brings the fields up instead of leaving the section out silently.
  if (!src) {
    if (calendar?.id || !hasFields) {
      return null;
    }

    return (
      <Box container className="gap-4">
        <div className="grid gap-1">
          <Heading level={3}>
            {__("Fields from other plugins", "eventkoi-lite")}
          </Heading>
          <p className="text-sm text-muted-foreground">
            {__(
              "Save this calendar to display fields from other plugins.",
              "eventkoi-lite"
            )}
          </p>
        </div>
      </Box>
    );
  }

  if (boxCount === 0) {
    return null;
  }

  const ready = boxCount > 0;
  const saveLabel = saving ? __("Saving…", "eventkoi-lite") : __("Save", "eventkoi-lite");

  const submitEmbed = () => {
    if (saving) return;
    postSubmit();
  };

  return (
    <Box container className="gap-4">
      <div className="flex items-start justify-between gap-4">
        <div className="grid gap-1">
          <div className="flex items-center gap-2">
            <Heading level={3}>
              {__("Fields from other plugins", "eventkoi-lite")}
            </Heading>
            {dirty && (
              <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">
                {__("Unsaved changes", "eventkoi-lite")}
              </span>
            )}
          </div>
          <p className="text-sm text-muted-foreground">
            {ready
              ? __(
                  "These save with the calendar. Use the Save button here to save them on their own.",
                  "eventkoi-lite"
                )
              : __("Loading fields from other plugins…", "eventkoi-lite")}
          </p>
        </div>
        {ready && (
          <div className="flex shrink-0 items-center gap-2">
            <Button type="button" disabled={saving} onClick={submitEmbed}>
              {saveLabel}
            </Button>
          </div>
        )}
      </div>

      <iframe
        ref={iframeRef}
        title={__("Fields from other plugins", "eventkoi-lite")}
        src={src}
        className="w-full"
        style={{
          height: ready ? `${modal && modalHeight ? modalHeight : height}px` : 0,
          border: "0",
          visibility: ready ? "visible" : "hidden",
        }}
      />

      {ready && (
        <div className="flex justify-end">
          <Button type="button" disabled={saving} onClick={submitEmbed}>
            {saveLabel}
          </Button>
        </div>
      )}
    </Box>
  );
}
