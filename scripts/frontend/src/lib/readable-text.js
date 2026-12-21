/**
 * Calendar colours with white text on them.
 *
 * Event text on a calendar colour is white. A colour too light for white
 * (under 4.5:1, the WCAG AA level for normal text) is shown a little deeper,
 * keeping its hue, until white text passes. Colours that already pass, and
 * colours it cannot read such as "transparent", come back unchanged.
 */
const channel = (value) => {
  const c = value / 255;
  return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
};

const toByte = (value) => {
  const c = Math.min(1, Math.max(0, value));
  return Math.round(
    255 * (c <= 0.0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) - 0.055)
  );
};

const luminance = ([r, g, b]) =>
  0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);

export const whiteContrast = (rgb) => 1.05 / (luminance(rgb) + 0.05);

export const parseColor = (color) => {
  const value = String(color || "").trim().toLowerCase();
  let match = value.match(/^#([0-9a-f]{3,8})$/);

  if (match) {
    let hex = match[1];
    if (hex.length === 3 || hex.length === 4) {
      hex = hex
        .slice(0, 3)
        .split("")
        .map((c) => c + c)
        .join("");
    }
    if (hex.length !== 6 && hex.length !== 8) {
      return null;
    }
    return [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16));
  }

  match = value.match(/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/);
  return match ? match.slice(1, 4).map(Number) : null;
};

// OKLab keeps the hue and strength of a colour while only its lightness moves.
const toOklab = ([r, g, b]) => {
  const lr = channel(r);
  const lg = channel(g);
  const lb = channel(b);
  const l = Math.cbrt(0.4122214708 * lr + 0.5363325363 * lg + 0.0514459929 * lb);
  const m = Math.cbrt(0.2119034982 * lr + 0.6806995451 * lg + 0.1073969566 * lb);
  const s = Math.cbrt(0.0883024619 * lr + 0.2817188376 * lg + 0.6299787005 * lb);
  return [
    0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s,
    1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s,
    0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s,
  ];
};

const fromOklab = ([L, a, b]) => {
  const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
  const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
  const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
  return [
    toByte(4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s),
    toByte(-1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s),
    toByte(-0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s),
  ];
};

const toHex = (rgb) =>
  "#" + rgb.map((v) => v.toString(16).padStart(2, "0")).join("");

export const accessibleCalendarColor = (color) => {
  const rgb = parseColor(color);
  if (!rgb || whiteContrast(rgb) >= 4.5) {
    return color;
  }

  const [L, a, b] = toOklab(rgb);
  let shade = rgb;
  for (let next = L; next > 0 && whiteContrast(shade) < 4.55; next -= 0.002) {
    shade = fromOklab([next, a, b]);
  }

  return toHex(shade);
};
