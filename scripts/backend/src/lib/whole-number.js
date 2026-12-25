/**
 * Typed text as a whole number that is never below 0, or "" when empty.
 *
 * @param {string} value Raw input value.
 * @return {string} Digits only.
 */
export function wholeNumber(value) {
  const number = Math.abs(Math.trunc(Number(value)));
  return String(value ?? "").trim() === "" || !Number.isFinite(number)
    ? ""
    : String(number);
}
