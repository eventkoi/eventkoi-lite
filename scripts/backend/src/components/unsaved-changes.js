import { ConfirmDialog } from "@/components/confirm-dialog";
import { LogoIcon } from "@/components/logo-icon";
import { Button } from "@/components/ui/button";
import { isDeepEqual } from "@/lib/utils";
import { __ } from "@wordpress/i18n";
import { CircleAlert, Loader2 } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";

/**
 * Where the admin app sits on screen, so a fixed bar covers exactly its
 * width (WordPress's menu takes 160px, 36px when folded, nothing on phones).
 */
function useAppBounds(active) {
  const [bounds, setBounds] = useState(null);

  useEffect(() => {
    if (!active) return undefined;
    const app = document.querySelector(".eventkoi-admin");
    if (!app) return undefined;
    const measure = () => {
      const rect = app.getBoundingClientRect();
      // Take the menu row's own height, so the cards below keep their gap.
      const menu = app.querySelector('header[data-ek-tour="app-header"]');
      const menuHeight = menu ? menu.getBoundingClientRect().height : 0;
      // On phones the WordPress toolbar scrolls away: follow it to the top.
      const bar = document.getElementById("wpadminbar");
      const top = Math.max(0, bar?.getBoundingClientRect().bottom || 0);
      setBounds((prev) =>
        prev &&
        prev.left === rect.left &&
        prev.width === rect.width &&
        prev.height === menuHeight &&
        prev.top === top
          ? prev
          : { left: rect.left, width: rect.width, height: menuHeight, top }
      );
    };
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(app);
    window.addEventListener("resize", measure);
    window.addEventListener("scroll", measure, { passive: true });
    return () => {
      observer.disconnect();
      window.removeEventListener("resize", measure);
      window.removeEventListener("scroll", measure);
    };
  }, [active]);

  return bounds;
}

/**
 * The toolbar that appears while a settings screen has unsaved changes. It
 * looks like the edit screens' top bar and sits over the menu row, so saving
 * always happens in the same place. Cmd/Ctrl+S saves too.
 */
export function SaveBar({ show, saving = false, onSave, onDiscard }) {
  const bounds = useAppBounds(show);
  const onSaveRef = useRef(onSave);
  onSaveRef.current = onSave;

  useEffect(() => {
    if (!show) return undefined;
    const onKey = (event) => {
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "s") {
        event.preventDefault();
        if (!saving) onSaveRef.current?.();
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [show, saving]);

  if (!show || !bounds) return null;

  return createPortal(
    <div
      data-ek-save-bar
      role="region"
      aria-label={__("Unsaved changes", "eventkoi-lite")}
      style={{
        top: bounds.top,
        left: bounds.left,
        width: bounds.width,
        height: Math.max(48, Math.round(bounds.height) || 56),
      }}
      className="eventkoi-admin fixed z-[45] flex items-center gap-3 md:gap-6 border-b bg-muted px-4 text-sm shadow-sm motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-top-2"
    >
      <div className="hidden shrink-0 items-center sm:flex">
        <LogoIcon />
      </div>
      <p className="min-w-0 truncate text-sm font-medium text-foreground" aria-live="polite">
        {__("Unsaved changes", "eventkoi-lite")}
      </p>
      <div className="ms-auto flex shrink-0 items-center gap-1 md:gap-2">
        <Button type="button" variant="ghost" className="h-8 px-3 md:px-4" onClick={onDiscard} disabled={saving}>
          {__("Discard", "eventkoi-lite")}
        </Button>
        <Button type="button" className="h-8 px-3 md:px-4" onClick={onSave} disabled={saving}>
          {saving ? (
            <span className="flex items-center gap-2">
              <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
              {__("Saving...", "eventkoi-lite")}
            </span>
          ) : (
            __("Save changes", "eventkoi-lite")
          )}
        </Button>
      </div>
    </div>,
    document.body
  );
}

/**
 * Ask before unsaved changes are thrown away: by a link, by leaving or
 * reloading the page, or by a switch on the screen itself (pass that action
 * to confirmLeave). Render the returned dialog once on the screen.
 */
export function useUnsavedChangesGuard(dirty, { description, staysOn } = {}) {
  const [pending, setPending] = useState(null);
  const dirtyRef = useRef(dirty);
  dirtyRef.current = dirty;
  const staysOnRef = useRef(staysOn);
  staysOnRef.current = staysOn;

  useEffect(() => {
    const onBeforeUnload = (event) => {
      if (!dirtyRef.current) return;
      event.preventDefault();
      event.returnValue = "";
    };

    const onClick = (event) => {
      if (
        !dirtyRef.current ||
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
      ) {
        return;
      }
      const link = event.target?.closest?.("a[href]");
      if (!link || link.target === "_blank" || link.hasAttribute("download")) {
        return;
      }
      const url = new URL(link.href, window.location.href);
      if (url.href === window.location.href) return;
      if (staysOnRef.current?.(url)) return;
      event.preventDefault();
      event.stopPropagation();
      setPending(() => () => {
        dirtyRef.current = false;
        window.location.href = url.href;
      });
    };

    window.addEventListener("beforeunload", onBeforeUnload);
    document.addEventListener("click", onClick, true);
    return () => {
      window.removeEventListener("beforeunload", onBeforeUnload);
      document.removeEventListener("click", onClick, true);
    };
  }, []);

  const confirmLeave = (action) => {
    if (!dirtyRef.current) {
      action();
      return;
    }
    setPending(() => action);
  };

  const dialog = (
    <ConfirmDialog
      open={pending !== null}
      onOpenChange={(open) => {
        if (!open) setPending(null);
      }}
      icon={<CircleAlert className="h-5 w-5 text-destructive" aria-hidden="true" />}
      title={__("Discard unsaved changes?", "eventkoi-lite")}
      description={description || __("Your changes on this screen haven't been saved.", "eventkoi-lite")}
      confirmLabel={__("Discard changes", "eventkoi-lite")}
      cancelLabel={__("Keep editing", "eventkoi-lite")}
      onConfirm={() => {
        const action = pending;
        setPending(null);
        action?.();
      }}
    />
  );

  return { confirmLeave, dialog };
}

/**
 * The same question for the editors that save from their top bar.
 *
 * Editors fill in defaults on their own (an empty date row, the field layout),
 * so a change counts only once the person has touched the screen. A new
 * version (after loading, saving or refreshing) starts over.
 *
 * @param {Object}   value           What the editor would save.
 * @param {Object}   options         Options.
 * @param {*}        options.version Changes when value comes from the server.
 * @param {boolean}  options.enabled Whether leaving can lose anything.
 * @param {Function} options.staysOn Tells whether an address keeps the editor open.
 */
export function useEditorGuard(
  value,
  { version = 0, enabled = true, staysOn } = {}
) {
  const touchedRef = useRef(false);
  const baselineRef = useRef(value);
  const versionRef = useRef(version);

  if (versionRef.current !== version) {
    versionRef.current = version;
    touchedRef.current = false;
  }
  if (!touchedRef.current) {
    baselineRef.current = value;
  }

  useEffect(() => {
    const touch = () => {
      touchedRef.current = true;
    };
    // Typing in the description happens in a frame, which only reports that
    // the page itself lost focus.
    const onBlur = () => {
      if (document.activeElement?.tagName === "IFRAME") touch();
    };
    window.addEventListener("pointerdown", touch, true);
    window.addEventListener("keydown", touch, true);
    window.addEventListener("input", touch, true);
    window.addEventListener("blur", onBlur);
    return () => {
      window.removeEventListener("pointerdown", touch, true);
      window.removeEventListener("keydown", touch, true);
      window.removeEventListener("input", touch, true);
      window.removeEventListener("blur", onBlur);
    };
  }, []);

  const dirty =
    enabled && touchedRef.current && !isDeepEqual(value, baselineRef.current);

  return useUnsavedChangesGuard(dirty, { staysOn });
}
