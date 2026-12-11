/**
 * Brings the checkout result notice into view when a buyer comes back from
 * checkout.
 *
 * The notice lives inside the ticket box, which on phones usually sits well
 * below the fold (under the featured image and event details), so without
 * this the buyer lands at the top of the page and sees no sign the order went
 * through.
 *
 * Only the first widget that asks gets to scroll, so a page with several
 * ticket boxes does not jump around. Focus moves to the notice too, so screen
 * readers announce it.
 */

let revealed = false;

function prefersReducedMotion(win) {
  try {
    return !!win?.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches;
  } catch (e) {
    return false;
  }
}

function isFullyInView(el, win) {
  if (!el?.getBoundingClientRect) {
    return false;
  }
  const rect = el.getBoundingClientRect();
  const viewportHeight =
    Number(win?.innerHeight) ||
    Number(win?.document?.documentElement?.clientHeight) ||
    0;
  if (!viewportHeight) {
    return false;
  }
  return rect.top >= 0 && rect.bottom <= viewportHeight;
}

function scrollToNotice(el, win, smooth) {
  try {
    el.scrollIntoView({
      behavior: smooth ? "smooth" : "auto",
      block: "center",
    });
  } catch (e) {
    // Older browsers take only a boolean.
    try {
      el.scrollIntoView(true);
    } catch (err) {
      // Nothing more to do.
    }
  }
}

/**
 * @param {HTMLElement|null} el  The notice element.
 * @param {Window} [win]         Window to work in (injectable for tests).
 * @return {boolean} True when this call scrolled, false when it did nothing.
 */
export function revealCheckoutNotice(
  el,
  win = typeof window !== "undefined" ? window : undefined,
) {
  if (revealed || !el || !win) {
    return false;
  }
  revealed = true;

  const smooth = !prefersReducedMotion(win);

  if (!isFullyInView(el, win)) {
    scrollToNotice(el, win, smooth);
  }

  try {
    el.focus({ preventScroll: true });
  } catch (e) {
    // Focus is a nicety; the scroll is what matters.
  }

  // Images above the ticket box that have not loaded yet can push it back
  // down after the scroll. Once the page has loaded, check again, unless the
  // buyer has started scrolling themselves.
  const doc = win.document;
  if (doc && doc.readyState !== "complete" && win.addEventListener) {
    let userScrolled = false;
    const markUserScroll = () => {
      userScrolled = true;
    };
    const userEvents = ["wheel", "touchmove", "keydown"];
    userEvents.forEach((type) =>
      win.addEventListener(type, markUserScroll, { passive: true }),
    );
    win.addEventListener(
      "load",
      () => {
        userEvents.forEach((type) =>
          win.removeEventListener(type, markUserScroll),
        );
        if (!userScrolled && el.isConnected !== false && !isFullyInView(el, win)) {
          scrollToNotice(el, win, false);
        }
      },
      { once: true },
    );
  }

  return true;
}

/** Test helper: forget that a notice was already revealed. */
export function resetRevealCheckoutNotice() {
  revealed = false;
}
