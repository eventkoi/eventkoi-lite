import { useRef } from "react";

// What was used last, so a dialog opened from code (no trigger of its own)
// knows where to return. Safari does not focus a clicked button, so clicks
// count too. A menu item is gone by then: its menu button takes over.
let lastUsed = null;

const remember = (target) => {
  const element = target?.closest?.(
    "a[href], button, input, select, textarea, [tabindex]"
  );
  if (!element || element.hasAttribute("data-radix-focus-guard")) return;
  const menu = element.closest('[role="menu"]');
  lastUsed = menu
    ? document.getElementById(menu.getAttribute("aria-labelledby")) || lastUsed
    : element;
};

if (typeof document !== "undefined") {
  document.addEventListener("focusin", (event) => remember(event.target), true);
  document.addEventListener(
    "pointerdown",
    (event) => remember(event.target),
    true
  );
}

/**
 * Focus handlers that put the keyboard back where it was once a dialog closes.
 *
 * @param {Object} props Dialog content props.
 * @return {Object} onOpenAutoFocus and onCloseAutoFocus.
 */
export function useReturnFocus({ onOpenAutoFocus, onCloseAutoFocus }) {
  const openerRef = useRef(null);

  return {
    onOpenAutoFocus: (event) => {
      openerRef.current = lastUsed;
      onOpenAutoFocus?.(event);
    },
    onCloseAutoFocus: (event) => {
      onCloseAutoFocus?.(event);
      const opener = openerRef.current;
      if (
        event.defaultPrevented ||
        !opener?.isConnected ||
        !opener.getClientRects().length
      ) {
        return;
      }
      event.preventDefault();
      opener.focus({ preventScroll: true });
    },
  };
}
