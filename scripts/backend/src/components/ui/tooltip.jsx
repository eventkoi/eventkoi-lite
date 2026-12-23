"use client"

import * as React from "react"
import * as TooltipPrimitive from "@radix-ui/react-tooltip"

import { cn } from "@/lib/utils"

const TooltipProvider = TooltipPrimitive.Provider

const TapContext = React.createContext(null)

// Touch screens have no hover, so a tap opens the tip and a second tap closes it.
const Tooltip = ({ open, defaultOpen = false, onOpenChange, ...props }) => {
  const [ownOpen, setOwnOpen] = React.useState(defaultOpen)
  const isOpen = open ?? ownOpen

  const setOpen = (next) => {
    setOwnOpen(next)
    onOpenChange?.(next)
  }

  return (
    <TapContext.Provider value={{ isOpen, setOpen }}>
      <TooltipPrimitive.Root open={isOpen} onOpenChange={setOpen} {...props} />
    </TapContext.Provider>
  )
}

const TooltipTrigger = React.forwardRef(({ onPointerDown, onClick, ...props }, ref) => {
  const tip = React.useContext(TapContext)
  const tap = React.useRef(null)

  return (
    <TooltipPrimitive.Trigger
      ref={ref}
      onPointerDown={(event) => {
        onPointerDown?.(event)
        tap.current =
          event.pointerType === "touch" ? { wasOpen: !!tip?.isOpen } : null
      }}
      onClick={(event) => {
        onClick?.(event)
        const touched = tap.current
        tap.current = null
        // Radix closes the tip on every click: open it right after that.
        if (touched && !touched.wasOpen) {
          requestAnimationFrame(() => tip?.setOpen(true))
        }
      }}
      {...props}
    />
  )
})
TooltipTrigger.displayName = TooltipPrimitive.Trigger.displayName

const TooltipContent = React.forwardRef(({ className, sideOffset = 4, ...props }, ref) => (
  <TooltipPrimitive.Content
    ref={ref}
    sideOffset={sideOffset}
    collisionPadding={12}
    className={cn(
      "z-50 max-w-[calc(100vw-24px)] overflow-hidden rounded-md border bg-popover px-3 py-1.5 text-sm text-popover-foreground shadow-md animate-in fade-in-0 zoom-in-95 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2",
      className
    )}
    {...props} />
))
TooltipContent.displayName = TooltipPrimitive.Content.displayName

export { Tooltip, TooltipTrigger, TooltipContent, TooltipProvider }
