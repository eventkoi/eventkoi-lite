/**
 * The page's reading direction, for Radix components: they default to left to
 * right and write that on their own element, whatever the page says.
 */
export const pageDirection = () =>
  typeof document !== "undefined" && document.documentElement.dir === "rtl"
    ? "rtl"
    : "ltr";
