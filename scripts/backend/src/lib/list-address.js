const LISTS = ["/events", "/calendars"];
const seen = {};

/** Remember how a list was left: its page, search, order and filters. */
export function rememberList(pathname, search) {
  if (LISTS.includes(pathname)) seen[pathname] = search || "";
}

/** The address that opens a list the way it was left. */
export function listAddress(pathname) {
  return pathname + (seen[pathname] || "");
}
