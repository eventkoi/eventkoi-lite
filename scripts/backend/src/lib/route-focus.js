import { useEffect, useRef } from "react";

// A screen change often removes the link that was just used, which drops
// focus on <body> with nothing announced. Send it to the new screen's title.
// Focus that survived the change is left where it is.
export function useRouteFocus(pathname) {
  const isFirst = useRef(true);

  useEffect(() => {
    if (isFirst.current) {
      isFirst.current = false;
      return undefined;
    }

    let tries = 0;
    let limit = 100;
    let timer;
    let target = null;

    // The new screen can arrive a moment after the route changes, so keep
    // checking for up to ten seconds, a little longer once the title is there,
    // and stop as soon as focus goes elsewhere.
    const attempt = () => {
      const active = document.activeElement;
      const lost = !active || active === document.body || active === document.documentElement;

      if (!lost && active !== target) {
        return;
      }

      if (lost) {
        const title = document.querySelector("#eventkoi-admin h1");
        if (title) {
          if (!title.hasAttribute("tabindex")) {
            title.setAttribute("tabindex", "-1");
          }
          title.style.outline = "none";
          title.focus({ preventScroll: true });
          if (!target) {
            limit = tries + 15;
          }
          target = title;
        }
      }

      tries += 1;
      if (tries < limit) {
        timer = setTimeout(attempt, 100);
      }
    };

    timer = setTimeout(attempt, 50);
    return () => clearTimeout(timer);
  }, [pathname]);
}
