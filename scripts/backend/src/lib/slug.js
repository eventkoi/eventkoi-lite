/**
 * Slug / key helpers.
 *
 * @package EventKoi
 */

// Letters that do not decompose to an ASCII base under Unicode NFD, so they need
// an explicit mapping before slugifying.
const NON_DECOMPOSING = {
  ß: "ss",
  æ: "ae",
  œ: "oe",
  ø: "o",
  ð: "d",
  þ: "th",
  ł: "l",
  đ: "d",
  ħ: "h",
};

/**
 * Fold accented/diacritic letters to their ASCII base (é→e, à→a, ç→c, ñ→n…).
 *
 * Mirrors what WordPress `remove_accents()` does on the PHP side. Without this,
 * the slug/key regexes treat every accented letter as a non-word character and
 * replace it with a separator, e.g. "Briançonnais" → "brian-onnais".
 *
 * @param {string} value Raw value.
 * @return {string} ASCII-folded value.
 */
export function foldAccents(value) {
  return String(value || "")
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .replace(/[ßæœøðþłđħ]/gi, (ch) =>
      NON_DECOMPOSING[ch.toLowerCase()] ?? ch
    );
}

/**
 * Turn typed text into slug characters while the person is still typing.
 *
 * Runs on every keystroke, so it must not trim the ends: a hyphen or space
 * typed at the end of the field is only there until the next letter arrives.
 * Trimming here deleted it at once, so "-madison" typed at the end came out
 * as "madison". Spaces and other separators become a single hyphen.
 *
 * @param {string} value Raw input value.
 * @return {string} Slug text that may still start or end with a hyphen.
 */
export function slugifyWhileTyping(value) {
  return foldAccents(value)
    .toLowerCase()
    .replace(/['"]/g, "")
    .replace(/[^a-z0-9]+/g, "-");
}

/**
 * Finished slug: the typing form with leading and trailing hyphens removed.
 *
 * Use when the field loses focus and for slugs built from a title. The server
 * runs sanitize_title() on save as well, which trims the same way.
 *
 * @param {string} value Raw input value.
 * @return {string} Clean slug.
 */
export function cleanSlug(value) {
  return slugifyWhileTyping(String(value || "").trim()).replace(/^-+|-+$/g, "");
}
