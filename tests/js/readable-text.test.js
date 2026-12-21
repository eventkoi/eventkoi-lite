import { describe, expect, it } from "vitest";
import {
  accessibleCalendarColor,
  parseColor,
  whiteContrast,
} from "../../scripts/frontend/src/lib/readable-text.js";

describe("accessibleCalendarColor", () => {
  it("keeps colours that already pass with white text", () => {
    expect(accessibleCalendarColor("#477C97")).toBe("#477C97");
    expect(accessibleCalendarColor("#2563eb")).toBe("#2563eb");
  });

  it("deepens colours too light for white until white passes", () => {
    for (const color of ["#E74C3C", "#3498DB", "#27AE60", "#E67E22", "#F1C40F", "#578CA7"]) {
      const shade = accessibleCalendarColor(color);
      expect(shade).not.toBe(color);
      expect(whiteContrast(parseColor(shade))).toBeGreaterThanOrEqual(4.5);
    }
  });

  it("only moves a colour as far as it needs to", () => {
    expect(accessibleCalendarColor("#E74C3C")).toBe("#d73c2e");
    expect(accessibleCalendarColor("#578CA7")).toBe("#487c97");
  });

  it("leaves colours it cannot read alone", () => {
    expect(accessibleCalendarColor("transparent")).toBe("transparent");
    expect(accessibleCalendarColor("")).toBe("");
    expect(accessibleCalendarColor(undefined)).toBe(undefined);
  });

  it("reads short hex and rgb() colours", () => {
    expect(parseColor("#abc")).toEqual([170, 187, 204]);
    expect(parseColor("rgb(231, 76, 60)")).toEqual([231, 76, 60]);
  });
});
