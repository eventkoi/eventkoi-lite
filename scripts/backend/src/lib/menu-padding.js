const GAP = 12;

/**
 * Room a pop-up keeps from the screen edges. The WordPress menu and toolbar
 * sit above our pop-ups, so stay clear of those too.
 */
export function getMenuPadding() {
  const pad = { top: GAP, right: GAP, bottom: GAP, left: GAP };
  const bar = document.getElementById("wpadminbar")?.getBoundingClientRect();
  if (bar) pad.top = Math.max(0, bar.bottom) + 8;

  const menu = document.getElementById("adminmenuwrap")?.getBoundingClientRect();
  if (!menu?.width) return pad;

  if (document.documentElement.dir === "rtl") {
    pad.right = Math.max(GAP, window.innerWidth - menu.left + 8);
  } else {
    pad.left = Math.max(GAP, menu.right + 8);
  }
  return pad;
}
