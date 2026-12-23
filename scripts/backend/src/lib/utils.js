import { formatTimezoneLabel } from "@/lib/date-utils";
import { __ } from "@wordpress/i18n";
import { clsx } from "clsx";
import { formatInTimeZone } from "date-fns-tz";
import { twMerge } from "tailwind-merge";

export function cn(...inputs) {
  return twMerge(clsx(inputs));
}

export function getWordPressTimezone() {
  const offset = parseFloat(eventkoi_params?.timezone_offset / 3600) || 0;
  const tz = eventkoi_params?.timezone_string?.trim();
  return tz || `Etc/GMT${offset > 0 ? "+" : ""}${-offset}`;
}

export function formatTimezone(
  dateString,
  format = eventkoi_params?.time_format === "24"
    ? "yyyy-MM-dd HH:mm"
    : "yyyy-MM-dd hh:mm a"
) {
  const tz = getWordPressTimezone();
  return formatInTimeZone(dateString, tz, format);
}

export function formatCurrency(amount, currency = "usd") {
  try {
    return new Intl.NumberFormat("en-US", {
      style: "currency",
      currency,
      minimumFractionDigits: 0,
      maximumFractionDigits: 2,
    }).format(amount / 100);
  } catch {
    return `$${amount}`;
  }
}

/**
 * Add the currency code to a formatted amount, unless the amount shows it already.
 *
 * @param {string} formatted Formatted amount, e.g. "$10" or "SGD 10".
 * @param {string} currency ISO currency code (e.g., "USD").
 * @return {string} Amount with the code shown once.
 */
export function withCurrencyCode(formatted, currency) {
  const code = String(currency || "USD").toUpperCase();
  return formatted.includes(code) ? formatted : `${formatted} ${code}`;
}

export function getCountryName(code) {
  try {
    return new Intl.DisplayNames(["en"], { type: "region" }).of(code);
  } catch {
    return code;
  }
}

export function getStatusLabel(status) {
  switch (status) {
    case "pending":
      return __("Pending payment", "eventkoi-lite");
    case "complete":
      return __("Completed", "eventkoi-lite");
    case "failed":
      return __("Payment failed", "eventkoi-lite");
    case "refunded":
      return __("Refunded", "eventkoi-lite");
    case "partially_refunded":
      return __("Partially refunded", "eventkoi-lite");
    default:
      return status;
  }
}

// Commonly used timezones (curated list)
export const commonTimezones = [
  { value: "local", label: "Local Time" },
  { value: "UTC", label: "UTC" },
  { value: "Asia/Singapore", label: "Asia/Singapore" },
  { value: "America/New_York", label: "America/New York" },
  { value: "Europe/London", label: "Europe/London" },
];

// Dynamically get all IANA timezones (browser must support it)
export function getAllTimezones() {
  if (typeof Intl.supportedValuesOf === "function") {
    return Intl.supportedValuesOf("timeZone").map((tz) => ({
      value: tz,
      label: tz,
    }));
  }
  return [];
}

// Current names of cities that browsers still list under an old one.
const TIMEZONE_OTHER_NAMES = {
  "Asia/Calcutta": ["Kolkata", "Mumbai", "Delhi", "India"],
  "Asia/Katmandu": ["Kathmandu", "Nepal"],
  "Asia/Rangoon": ["Yangon", "Myanmar"],
  "Asia/Saigon": ["Ho Chi Minh", "Vietnam"],
  "Europe/Kiev": ["Kyiv", "Ukraine"],
};

/**
 * Words that find a timezone in the picker, besides its label.
 *
 * @param {Object} tz Timezone option.
 * @return {string[]} Search words.
 */
export function timezoneKeywords(tz) {
  return [
    tz.value,
    ...(TIMEZONE_OTHER_NAMES[tz.value] || []),
  ];
}

/**
 * Match a timezone search by plain text, ignoring accents, "_" and "/".
 *
 * @param {string} value Label in the list.
 * @param {string} search What was typed.
 * @param {string[]} keywords Other words from timezoneKeywords().
 * @return {number} 0 hides the row, higher comes first.
 */
export function filterTimezone(value, search, keywords = []) {
  const plain = (text) =>
    text
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/[\s_/]+/g, " ")
      .trim()
      .toLowerCase();
  const wanted = plain(search);
  const label = plain(value);

  if (label.startsWith(wanted)) {
    return 1;
  }
  if (label.includes(wanted)) {
    return 0.9;
  }

  const words = keywords.map(plain);
  if (words.includes(wanted)) {
    return 0.95;
  }
  if (words.some((word) => word.startsWith(wanted))) {
    return 0.8;
  }
  return words.some((word) => word.includes(wanted)) ? 0.7 : 0;
}

// Combined list: common zones first, then the rest
export function getTimezoneList() {
  const allZones = getAllTimezones();
  return [
    ...commonTimezones,
    ...allZones.filter(
      (tz) => !commonTimezones.some((c) => c.value === tz.value)
    ),
  ];
}

export function groupTimezones() {
  // Figure out site default based on your priority
  const siteDefaultValue =
    eventkoi_params?.timezone_override || eventkoi_params?.timezone || "UTC";

  const siteDefault = {
    value: siteDefaultValue,
    label: `Site Default (${formatTimezoneLabel(
      siteDefaultValue,
      "24",
      false
    )})`,
  };

  // Browser-detected local timezone
  const localTz = Intl.DateTimeFormat().resolvedOptions().timeZone;

  const popularZones = [
    siteDefault,
    { value: "local", label: `Local Time (${localTz})` },
    { value: "UTC", label: "UTC" },
  ].filter(
    (tz, index, zones) =>
      zones.findIndex((candidate) => candidate.value === tz.value) === index
  );

  const allZones = getAllTimezones();

  // Remove duplicates so they don't appear again
  const filteredZones = allZones.filter(
    (tz) =>
      tz.value !== "UTC" &&
      tz.value !== "local" &&
      tz.value !== siteDefaultValue
  );

  // Group by first segment (continent/region)
  const grouped = filteredZones.reduce((acc, tz) => {
    const [region] = tz.value.split("/");
    if (!acc[region]) acc[region] = [];
    acc[region].push(tz);
    return acc;
  }, {});

  // Sort groups and items alphabetically for tidiness
  Object.keys(grouped).forEach((region) => {
    grouped[region].sort((a, b) => a.label.localeCompare(b.label));
  });

  const sortedGrouped = Object.fromEntries(
    Object.entries(grouped).sort(([a], [b]) => a.localeCompare(b))
  );

  // Popular group always first
  return {
    Popular: popularZones,
    ...sortedGrouped,
  };
}

export function formatCurrencyBreakdownParts(
  amountsByCurrency,
  fallbackCurrency = "USD",
  fallbackAmount = 0
) {
  const entries = Object.entries(amountsByCurrency || {})
    .map(([code, amount]) => [
      String(code || "").toUpperCase(),
      Number(amount || 0),
    ])
    .filter(
      ([code, amount]) =>
        /^[A-Z]{3}$/.test(code) && Number.isFinite(amount) && amount > 0
    )
    .sort(([a], [b]) => a.localeCompare(b));

  if (!entries.length) {
    return [formatCurrency(Number(fallbackAmount || 0), fallbackCurrency)];
  }

  return entries.map(([code, amount]) =>
    formatCurrency(Number(amount || 0), code)
  );
}

export function getCurrencySymbol(currency = "USD") {
  try {
    const parts = new Intl.NumberFormat(undefined, {
      style: "currency",
      currency,
      currencyDisplay: "symbol",
      minimumFractionDigits: 0,
      maximumFractionDigits: 0,
    }).formatToParts(0);
    const symbol = parts.find((part) => part.type === "currency")?.value;
    return symbol || currency;
  } catch {
    return currency;
  }
}

// Lowercases a label for use mid-sentence, keeping acronyms such as "QA".
export function lowerLabel(text) {
  return String(text || "")
    .split(" ")
    .map((word) =>
      word.length > 1 && /[A-Z]/.test(word) && word === word.toUpperCase()
        ? word
        : word.toLowerCase()
    )
    .join(" ");
}

export function isDeepEqual(a, b) {
  if (a === b) return true;
  if (typeof a !== typeof b || a === null || b === null) return false;
  if (typeof a !== "object") return false;

  if (Array.isArray(a) || Array.isArray(b)) {
    if (!Array.isArray(a) || !Array.isArray(b) || a.length !== b.length) {
      return false;
    }
    return a.every((item, index) => isDeepEqual(item, b[index]));
  }

  const aKeys = Object.keys(a);
  const bKeys = Object.keys(b);
  if (aKeys.length !== bKeys.length) return false;

  return aKeys.every(
    (key) =>
      Object.prototype.hasOwnProperty.call(b, key) &&
      isDeepEqual(a[key], b[key])
  );
}
