/**
 * The site's own words for am and pm, as WordPress translates them.
 *
 * Many languages keep "am", or only spell it their own way ("a.m."). Those
 * stay with the plain form. Others have a word of their own, like "上午".
 */
const PLAIN = /^[ap]\.?\s?m\.?$/i;

/**
 * @param {number}  hour  Hour of the day, 0 to 23.
 * @param {boolean} upper Whether the format asks for capitals.
 * @returns {string}
 */
export function getMeridiem(hour, upper = false) {
  const plain = hour < 12 ? "am" : "pm";
  const key = upper ? plain.toUpperCase() : plain;
  const words =
    typeof window !== "undefined" ? window.eventkoi_params?.meridiem : null;
  const word = String(words?.[key] || "").trim();

  return !word || PLAIN.test(word) ? key : word;
}

/**
 * Put am or pm on a short time: "11am", or "上午11" where it comes first.
 *
 * @param {string} time      Time without it, e.g. "11" or "11:30".
 * @param {number} hour      Hour of the day, 0 to 23.
 * @param {string} phpFormat The site's time format, which has the order.
 * @returns {string}
 */
export function withMeridiem(time, hour, phpFormat = "g:i a") {
  const word = getMeridiem(hour);

  if (PLAIN.test(word)) {
    return `${time}${word}`;
  }

  const leading = /a(\s*)[gh]/i.exec(phpFormat);

  return leading ? `${word}${leading[1]}${time}` : `${time} ${word}`;
}

/**
 * Whether the site writes am or pm before the time.
 *
 * @param {string} phpFormat The site's time format.
 * @returns {boolean}
 */
export function hasLeadingMeridiem(phpFormat = "g:i a") {
  return !PLAIN.test(getMeridiem(0)) && /a\s*[gh]/i.test(phpFormat);
}

/**
 * The same word for the hours beside the week, where plain ones are capitals.
 *
 * @param {number} hour Hour of the day, 0 to 23.
 * @returns {string}
 */
export function getHourMeridiem(hour) {
  const word = getMeridiem(hour);

  return PLAIN.test(word) ? word.toUpperCase() : word;
}

/**
 * Use the site's words in a time that was already formatted.
 *
 * @param {string} text      Formatted time, which may say "am" or "PM".
 * @param {string} phpFormat The site's time format, which has the casing.
 * @returns {string}
 */
export function localizeMeridiem(text, phpFormat) {
  const upper = phpFormat.includes("A");

  if (!upper && !phpFormat.includes("a")) {
    return text;
  }

  return text.replace(/\b(am|pm|AM|PM)\b/g, (match) =>
    getMeridiem(match.toLowerCase() === "am" ? 0 : 12, upper)
  );
}
