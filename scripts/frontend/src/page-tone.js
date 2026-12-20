/**
 * Tell the stylesheet what our blocks sit on.
 *
 * The calendar, the lists and the event pages have greys of their own, picked
 * for a light page. On a dark theme the day numbers, the timezone and the
 * event's date were nearly invisible, and on a tinted one the calendar's lines
 * were. Nothing is marked on a light page.
 */

const readColor = (() => {
  let context;

  return (value) => {
    if (!context) {
      const canvas = document.createElement("canvas");
      canvas.width = 1;
      canvas.height = 1;
      context = canvas.getContext("2d", { willReadFrequently: true });
    }
    if (!context) {
      return null;
    }
    context.clearRect(0, 0, 1, 1);
    context.fillStyle = "rgba(0, 0, 0, 0)";
    context.fillStyle = value;
    context.fillRect(0, 0, 1, 1);
    return context.getImageData(0, 0, 1, 1).data;
  };
})();

const luminance = ([red, green, blue]) => {
  const [r, g, b] = [red, green, blue].map((part) => {
    const value = part / 255;
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
  });

  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

// The solid colour behind an element, or null where that is a picture, a
// gradient or see-through.
const backgroundBehind = (element) => {
  for (let el = element; el; el = el.parentElement) {
    const style = window.getComputedStyle(el);
    if (style.backgroundImage !== "none") {
      return null;
    }
    const color = readColor(style.backgroundColor);
    if (!color) {
      return null;
    }
    if (color[3] > 250) {
      return color;
    }
    if (color[3] > 0) {
      return null;
    }
  }

  return [255, 255, 255, 255];
};

const toneBehind = (element) => {
  const background = backgroundBehind(element);

  if (!background) {
    // Light text means the site expects something dark behind it.
    const text = readColor(
      window.getComputedStyle(element.parentElement || element).color
    );
    return { tone: text && luminance(text) > 0.6 ? "dark" : "light" };
  }

  const light = luminance(background);
  const tone = light < 0.3 ? "dark" : light < 0.82 ? "tint" : "light";

  return { tone, color: `rgb(${background.slice(0, 3).join(", ")})` };
};

const markTone = () => {
  document.querySelectorAll(".eventkoi-front").forEach((front) => {
    if (front.id === "eventkoi-portal-host") {
      return;
    }
    const { tone, color } = toneBehind(front);
    front.classList.toggle("ek-on-dark", tone === "dark");
    front.classList.toggle("ek-on-tint", tone === "tint");
    if (color) {
      front.style.setProperty("--ek-page-background", color);
    } else {
      front.style.removeProperty("--ek-page-background");
    }
  });

  document.documentElement.classList.toggle(
    "eventkoi-page-dark",
    toneBehind(document.body).tone === "dark"
  );
};

const start = () => {
  if (!document.querySelector(".eventkoi-front")) {
    return;
  }

  markTone();
  window.addEventListener("load", markTone, { once: true });

  // Themes with a light and dark switch change a class or attribute here.
  let queued = 0;
  const observer = new MutationObserver(() => {
    window.clearTimeout(queued);
    queued = window.setTimeout(markTone, 60);
  });
  [document.documentElement, document.body].forEach((node) =>
    observer.observe(node, { attributes: true })
  );
};

if (typeof window !== "undefined") {
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", start);
  } else {
    start();
  }
}

export { luminance, toneBehind };
