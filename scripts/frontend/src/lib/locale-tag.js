/**
 * Turn a WordPress locale into a language tag the browser accepts.
 *
 * WordPress locales can have a third part, as in de_DE_formal, nl_NL_formal
 * or pt_PT_ao90. Swapping only the first underscore gives "de-DE_formal",
 * which Intl rejects, and every date and calendar on those sites failed to
 * render. Dates only need the language and region, so the rest is dropped.
 *
 * @param {string} locale   WordPress locale, e.g. "de_DE_formal".
 * @param {string} fallback Tag used when nothing valid is left.
 * @returns {string} A valid tag, e.g. "de-DE".
 */
export function toLocaleTag(locale, fallback = "en") {
  const parts = String(locale || "")
    .trim()
    .replace(/_/g, "-")
    .split("-")
    .filter(Boolean);

  for (let size = Math.min(parts.length, 2); size > 0; size--) {
    const tag = parts.slice(0, size).join("-");
    try {
      return Intl.getCanonicalLocales(tag)[0] || fallback;
    } catch (e) {
      // Not a valid tag; try the language on its own.
    }
  }

  return fallback;
}
