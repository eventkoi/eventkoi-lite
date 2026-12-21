"use client";

import { NewTabNote } from "@/components/new-tab-note";
import { Box } from "@/components/box";
import { Button } from "@/components/ui/button";
import { upgradeUrl } from "@/lib/upgrade-url";
import { cn } from "@/lib/utils";
import { __ } from "@wordpress/i18n";

// Correct filled Zap icon (from Lucide, your version)
function ZapFilled({ className }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="currentColor"
      stroke="none"
      width={20}
      height={20}
      className={cn("inline-block align-middle text-foreground shrink-0", className)}
      aria-hidden="true"
    >
      <path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z" />
    </svg>
  );
}

const features = [
  __("Recurring events", "eventkoi-lite"),
  __("Unlimited calendars", "eventkoi-lite"),
  __("Custom fields and taxonomies", "eventkoi-lite"),
  __("Reusable locations", "eventkoi-lite"),
  __("Eventbrite and .ics sync", "eventkoi-lite"),
  __("Customisable email templates", "eventkoi-lite"),
  __("Frontend event submissions", "eventkoi-lite"),
  __(
    "Advanced integrations for Elementor, Beaver Builder, Divi, and Bricks",
    "eventkoi-lite"
  ),
  __("Priority support", "eventkoi-lite"),
  __("15 day money-back guarantee", "eventkoi-lite"),
];

export function ProLaunch({
  className,
  headline,
  minimal = false,
  source = "dashboard",
}) {
  return (
    <Box container className={cn("border-[#B8D7D4] gap-8", className)}>
      <div className="flex flex-col-reverse gap-3 sm:flex-row sm:gap-4">
        {/* Left: Text + Button + Features */}
        <div className="flex-1 min-w-0">
          <div className="flex items-center gap-[6px] mb-3">
            <ZapFilled />
            <div className="!m-0 !p-0 text-foreground text-[20px] font-medium">
              {headline ? headline : __("Access Pro features", "eventkoi-lite")}
            </div>
          </div>
          <div className="text-sm leading-[1.6] text-muted-foreground mb-4">
            {__(
              "Thanks for using EventKoi Lite. Get an exclusive 10% discount on all Pro plans when you upgrade today.",
              "eventkoi-lite"
            )}
          </div>

          <Button
            asChild
            className={cn(
              "bg-[#3A6667] hover:bg-[#325c5c] min-w-[140px] text-white font-medium text-sm px-5 py-2 rounded-sm"
            )}
            size="sm"
          >
            <a
              href={upgradeUrl("upgrade-banner", source)}
              target="_blank"
              rel="noopener noreferrer"
            >
              {__("Claim discount", "eventkoi-lite")}
            <NewTabNote /></a>
          </Button>
        </div>
        {/* Right: 10% Discount */}
        <div className="flex flex-row items-end gap-2 sm:flex-col sm:items-center sm:gap-0 min-w-[82px] select-none">
          <span
            className="text-[44px] sm:text-[60px] leading-[1] tracking-[-3px] block font-bold"
            style={{
              background:
                "linear-gradient(103deg, #2B4244 29.71%, #8CBCB9 57.08%, #4E8888 80.54%)",
              WebkitBackgroundClip: "text",
              backgroundClip: "text",
              WebkitTextFillColor: "transparent",
            }}
          >
            10%
          </span>
          <span className="font-bold uppercase tracking-wide text-[16px] text-[#3A6667] mb-1 sm:mb-0 sm:mt-[4px]">
            {__("Discount", "eventkoi-lite")}
          </span>
        </div>
      </div>

      {!minimal && (
        <>
          <hr className="border-t border-[#E1E7E8]" />
          <ul className="space-y-4 pl-0 mb-0">
            {features.map((feature) => (
              <li
                key={feature}
                className="flex items-center gap-[6px] text-[15px] text-[#263130] font-normal"
              >
                <ZapFilled className="w-4 h-4" />
                {feature}
              </li>
            ))}
          </ul>
        </>
      )}
    </Box>
  );
}
