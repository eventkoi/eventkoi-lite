/**
 * Reading spreadsheets saved as CSV, and matching their columns to event fields.
 */

const DELIMITERS = [",", ";", "\t", "|"];

// What a file that is not UTF-8 is most likely saved in, by site language.
const LEGACY_ENCODINGS = {
  ar: "windows-1256",
  fa: "windows-1256",
  he: "windows-1255",
  el: "windows-1253",
  tr: "windows-1254",
  ru: "windows-1251",
  uk: "windows-1251",
  bg: "windows-1251",
  sr: "windows-1251",
  pl: "windows-1250",
  cs: "windows-1250",
  sk: "windows-1250",
  hu: "windows-1250",
  ro: "windows-1250",
  hr: "windows-1250",
  sl: "windows-1250",
  ja: "shift_jis",
  ko: "euc-kr",
  zh: "gb18030",
};

/**
 * Turn the bytes of a file into text.
 *
 * @param {ArrayBuffer} buffer File contents.
 * @param {string}      locale Site language, such as pt_BR.
 * @return {string}
 */
export function decodeCsv(buffer, locale = "") {
  const bytes = new Uint8Array(buffer);

  if (bytes[0] === 0xff && bytes[1] === 0xfe) {
    return new TextDecoder("utf-16le").decode(bytes);
  }
  if (bytes[0] === 0xfe && bytes[1] === 0xff) {
    return new TextDecoder("utf-16be").decode(bytes);
  }

  try {
    return new TextDecoder("utf-8", { fatal: true }).decode(bytes);
  } catch {
    const language = String(locale).slice(0, 2).toLowerCase();
    return new TextDecoder(LEGACY_ENCODINGS[language] || "windows-1252").decode(
      bytes
    );
  }
}

/**
 * Split text into records, keeping quoted line breaks and separators.
 *
 * @param {string} text      File text.
 * @param {string} delimiter Separator.
 * @param {number} limit     Stop after this many records.
 * @return {{records: string[][], unclosed: boolean}}
 */
function splitRecords(text, delimiter, limit = Infinity) {
  const records = [];
  let record = [];
  let cell = "";
  let quoted = false;
  let atStart = true;

  const endCell = () => {
    record.push(cell);
    cell = "";
    atStart = true;
  };

  for (let i = 0; i < text.length; i++) {
    const char = text[i];

    if (quoted) {
      if (char !== '"') {
        cell += char;
      } else if (text[i + 1] === '"') {
        cell += '"';
        i++;
      } else {
        quoted = false;
      }
    } else if (char === '"' && atStart) {
      quoted = true;
      atStart = false;
      cell = "";
    } else if (char === delimiter) {
      endCell();
    } else if (char === "\n" || char === "\r") {
      if (char === "\r" && text[i + 1] === "\n") {
        i++;
      }
      endCell();
      records.push(record);
      record = [];
      if (records.length >= limit) {
        return { records, unclosed: false };
      }
    } else {
      cell += char;
      if (char !== " ") {
        atStart = false;
      }
    }
  }

  if (cell !== "" || record.length > 0 || quoted) {
    endCell();
    records.push(record);
  }

  return { records, unclosed: quoted };
}

const isEmpty = (record) => record.every((cell) => cell.trim() === "");

/**
 * Find the separator that splits the first rows into the most even columns.
 *
 * @param {string} text File text.
 * @return {string}
 */
function detectDelimiter(text) {
  let best = { delimiter: ",", score: 0 };

  DELIMITERS.forEach((delimiter) => {
    const rows = splitRecords(text, delimiter, 20).records.filter(
      (record) => !isEmpty(record)
    );
    const width = rows[0]?.length || 0;
    if (width < 2) {
      return;
    }
    const even = rows.filter((row) => row.length === width).length;
    const score = width * (even / rows.length);
    if (score > best.score) {
      best = { delimiter, score };
    }
  });

  return best.delimiter;
}

/**
 * Read a CSV file.
 *
 * @param {string} input File text.
 * @return {{headers: string[], rows: {row: number, cells: string[]}[], error: string}}
 *   Rows keep the number they have in the spreadsheet. The error is one of
 *   "empty", "binary", "unclosed", "no-headers", "no-rows" or an empty string.
 */
export function parseCsv(input) {
  const fail = (error) => ({ headers: [], rows: [], error });
  let text = String(input).replace(/^\uFEFF/, "");

  // A spreadsheet that was renamed instead of saved as CSV.
  if (text.startsWith("PK\u0003\u0004") || text.includes("\u0000")) {
    return fail("binary");
  }
  if (text.trim() === "") {
    return fail("empty");
  }

  // Excel can name the separator on a first line of its own.
  let delimiter = "";
  let skipped = 0;
  const named = text.match(/^"?sep=(.)"?(\r\n|\n|\r)/i);
  if (named) {
    delimiter = named[1];
    text = text.slice(named[0].length);
    skipped = 1;
  }

  const { records, unclosed } = splitRecords(
    text,
    delimiter || detectDelimiter(text)
  );
  if (unclosed) {
    return fail("unclosed");
  }

  const top = records.findIndex((record) => !isEmpty(record));
  if (top === -1) {
    return fail("empty");
  }

  const rows = [];
  records.forEach((cells, index) => {
    if (index > top && !isEmpty(cells)) {
      rows.push({ row: index + 1 + skipped, cells });
    }
  });

  // Columns past the last named one only count when something is in them.
  const width = [records[top], ...rows.map(({ cells }) => cells)].reduce(
    (most, cells) => {
      let length = cells.length;
      while (length > 0 && cells[length - 1].trim() === "") {
        length--;
      }
      return Math.max(most, length);
    },
    0
  );
  const headers = Array.from({ length: width }, (_, index) =>
    (records[top][index] || "").replace(/\s+/g, " ").trim()
  );

  if (headers.some((header) => looksLikeDate(header))) {
    return fail("no-headers");
  }
  if (rows.length === 0) {
    return fail("no-rows");
  }

  return { headers, rows, error: "" };
}

function looksLikeDate(text) {
  return /^(\d{4}[-/.]\d{1,2}[-/.]\d{1,2}|\d{1,2}[-/.]\d{1,2}[-/.]\d{2,4})\b/.test(
    text
  );
}

const ALIASES = {
  title: ["title", "name", "event", "subject", "summary", "event title", "event name"],
  description: ["description", "content", "details", "body", "about", "event description", "event content", "event details"],
  start_date: ["start date", "date", "start", "starts", "begin date", "date start", "from", "event start date", "event date", "event start", "start datetime", "start date time"],
  start_time: ["start time", "time", "begin time", "time start", "event start time", "event time"],
  end_date: ["end date", "end", "ends", "date end", "finish date", "until", "to", "event end date", "event end", "end datetime", "end date time"],
  end_time: ["end time", "time end", "finish time", "event end time"],
  all_day: ["all day", "allday", "all day event", "full day", "is all day"],
  location: ["location", "venue", "venue name", "location name", "place", "where", "event location", "event venue", "event venue name"],
  address: ["address", "venue address", "location address", "street", "street address", "event address"],
  image: ["image", "image url", "image link", "featured image", "photo", "picture", "event image", "event featured image"],
  calendar: ["calendar", "calendars", "calendar name", "event calendar"],
};

const normalizeName = (name) =>
  String(name)
    .replace(/([a-z])([A-Z])/g, "$1 $2")
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .toLowerCase()
    .replace(/[^\p{L}\p{N}]+/gu, " ")
    .trim();

/**
 * Match columns to fields by their names. Each column is used once.
 *
 * @param {string[]}                       headers Column names.
 * @param {{key: string, label: string}[]} fields  Fields, with their label in the site's language.
 * @return {Object<string, number>} Column index by field, only where one fits.
 */
export function guessMapping(headers, fields) {
  const names = headers.map(normalizeName);
  const used = new Set();
  const mapping = {};

  fields.forEach(({ key, label }) => {
    const wanted = [normalizeName(label), ...(ALIASES[key] || [])];
    for (const name of wanted) {
      const index = names.findIndex((each, i) => each === name && !used.has(i));
      if (index !== -1) {
        mapping[key] = index;
        used.add(index);
        return;
      }
    }
  });

  return mapping;
}

/**
 * Tell whether numeric dates start with the day or the month.
 *
 * @param {string[]} values Date cells.
 * @return {{numeric: boolean, order: string}} Whether there are dates such as
 *   03/04/2027 at all, and "dmy" or "mdy" when the dates themselves settle it.
 */
export function detectDateOrder(values) {
  let numeric = false;
  let day = 0;
  let month = 0;

  values.forEach((value) => {
    const match = String(value)
      .trim()
      .match(/^(\p{Nd}{1,2})\s?[-/.]\s?(\p{Nd}{1,2})\s?[-/.]\s?\p{Nd}{2,4}/u);
    if (!match) {
      return;
    }
    numeric = true;
    if (toNumber(match[1]) > 12) day++;
    if (toNumber(match[2]) > 12) month++;
  });

  let order = "";
  if (day !== month) {
    order = day > month ? "dmy" : "mdy";
  }

  return { numeric, order };
}

function toNumber(digits) {
  return Number(
    digits.replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x660).replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 0x6f0)
  );
}

/**
 * Pick the cells of a row that are matched to a field.
 *
 * @param {{row: number, cells: string[]}} row     Row.
 * @param {Object<string, number>}         mapping Column index by field.
 * @return {Object}
 */
export function mapRow({ row, cells }, mapping) {
  const mapped = { row };
  Object.entries(mapping).forEach(([field, index]) => {
    mapped[field] = (cells[index] || "").trim();
  });
  return mapped;
}

/**
 * Write rows as CSV that spreadsheets open with the right characters.
 *
 * @param {string[][]} rows Rows.
 * @return {string}
 */
export function toCsv(rows) {
  const cell = (value) =>
    /[",\r\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value;

  return "\uFEFF" + rows.map((row) => row.map(cell).join(",")).join("\r\n") + "\r\n";
}
