"use client";

import * as PopoverPrimitive from "@radix-ui/react-popover";
import * as React from "react";

import { getMenuPadding } from "@/lib/menu-padding";
import { cn } from "@/lib/utils";

const Popover = PopoverPrimitive.Root;
const PopoverTrigger = PopoverPrimitive.Trigger;
const PopoverAnchor = PopoverPrimitive.Anchor;

// Screen readers announce the panel by the button that opened it.
const nameAfterTrigger = (node) => {
  if (!node?.id || node.hasAttribute("aria-labelledby")) return;
  if (node.getAttribute("aria-label")) return;
  const trigger = document.querySelector(`[aria-controls="${node.id}"]`);
  const name =
    trigger?.getAttribute("aria-label") || trigger?.textContent?.trim();
  if (name) node.setAttribute("aria-label", name);
};

const PopoverContent = React.forwardRef(
  ({ className, align = "center", sideOffset = 4, ...props }, ref) => {
    // 🔑 Look up the container when rendering, not at import
    const container =
      typeof document !== "undefined"
        ? document.querySelector(".eventkoi-admin") || document.body
        : undefined;

    const setRef = React.useCallback(
      (node) => {
        nameAfterTrigger(node);
        if (typeof ref === "function") ref(node);
        else if (ref) ref.current = node;
      },
      [ref]
    );

    return (
      <PopoverPrimitive.Portal container={container}>
        <PopoverPrimitive.Content
          ref={setRef}
          align={align}
          sideOffset={sideOffset}
          collisionPadding={getMenuPadding()}
          className={cn(
            "z-50 w-72 rounded-md border bg-popover p-4 text-popover-foreground shadow-md outline-none " +
              "data-[state=open]:animate-in data-[state=closed]:animate-out " +
              "data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 " +
              "data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 " +
              "data-[side=bottom]:slide-in-from-top-2 " +
              "data-[side=left]:slide-in-from-right-2 " +
              "data-[side=right]:slide-in-from-left-2 " +
              "data-[side=top]:slide-in-from-bottom-2",
            className
          )}
          {...props}
        />
      </PopoverPrimitive.Portal>
    );
  }
);

PopoverContent.displayName = PopoverPrimitive.Content.displayName;

export { Popover, PopoverAnchor, PopoverContent, PopoverTrigger };
