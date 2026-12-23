import { formatTimezoneLabel } from "@/lib/date-utils";
import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";

export function cn(...inputs) {
  return twMerge(clsx(inputs));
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
    window.eventkoi_params?.timezone_override || window.eventkoi_params?.timezone || "UTC";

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
