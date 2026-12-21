import * as React from "react"

import { cn } from "@/lib/utils"

const FADE_WIDTH = 40

// Fades the side of a wide table that still has columns hidden, so it is
// clear on small screens that the table scrolls sideways.
function useScrollFade(scrollRef) {
  const [mask, setMask] = React.useState(undefined)

  React.useEffect(() => {
    const el = scrollRef.current
    if (!el || typeof ResizeObserver === "undefined") return undefined

    const update = () => {
      const max = el.scrollWidth - el.clientWidth
      if (max <= 1) {
        setMask(undefined)
        return
      }
      const rtl = getComputedStyle(el).direction === "rtl"
      const pos = rtl ? -el.scrollLeft : el.scrollLeft
      const fromStart = pos > 1
      const fromEnd = pos < max - 1
      const fadeLeft = rtl ? fromEnd : fromStart
      const fadeRight = rtl ? fromStart : fromEnd
      if (!fadeLeft && !fadeRight) {
        setMask(undefined)
        return
      }
      const left = fadeLeft ? `transparent 0, #000 ${FADE_WIDTH}px` : "#000 0"
      const right = fadeRight
        ? `#000 calc(100% - ${FADE_WIDTH}px), transparent 100%`
        : "#000 100%"
      const gradient = `linear-gradient(to right, ${left}, ${right})`
      setMask((prev) => (prev?.maskImage === gradient ? prev : { maskImage: gradient, WebkitMaskImage: gradient }))
    }

    update()
    el.addEventListener("scroll", update, { passive: true })
    const observer = new ResizeObserver(update)
    observer.observe(el)
    if (el.firstElementChild) observer.observe(el.firstElementChild)
    return () => {
      el.removeEventListener("scroll", update)
      observer.disconnect()
    }
  }, [scrollRef])

  return mask
}

const Table = React.forwardRef(({ className, ...props }, ref) => {
  const scrollRef = React.useRef(null)
  const mask = useScrollFade(scrollRef)

  return (
    <div ref={scrollRef} className="relative w-full overflow-auto" style={mask}>
      <table
        ref={ref}
        className={cn("w-full caption-bottom text-sm", className)}
        {...props} />
    </div>
  )
})
Table.displayName = "Table"

const TableHeader = React.forwardRef(({ className, ...props }, ref) => (
  <thead ref={ref} className={cn("[&_tr]:border-b", className)} {...props} />
))
TableHeader.displayName = "TableHeader"

const TableBody = React.forwardRef(({ className, ...props }, ref) => (
  <tbody
    ref={ref}
    className={cn("[&_tr:last-child]:border-0", className)}
    {...props} />
))
TableBody.displayName = "TableBody"

const TableFooter = React.forwardRef(({ className, ...props }, ref) => (
  <tfoot
    ref={ref}
    className={cn("border-t bg-muted/50 font-medium [&>tr]:last:border-b-0", className)}
    {...props} />
))
TableFooter.displayName = "TableFooter"

const TableRow = React.forwardRef(({ className, ...props }, ref) => (
  <tr
    ref={ref}
    className={cn(
      "border-b transition-colors hover:bg-muted/50 data-[state=selected]:bg-muted",
      className
    )}
    {...props} />
))
TableRow.displayName = "TableRow"

const TableHead = React.forwardRef(({ className, ...props }, ref) => (
  <th
    ref={ref}
    className={cn(
      "h-12 px-4 text-left align-middle font-medium text-muted-foreground [&:has([role=checkbox])]:pr-0",
      className
    )}
    {...props} />
))
TableHead.displayName = "TableHead"

const TableCell = React.forwardRef(({ className, ...props }, ref) => (
  <td
    ref={ref}
    className={cn("p-4 align-middle [&:has([role=checkbox])]:pr-0", className)}
    {...props} />
))
TableCell.displayName = "TableCell"

const TableCaption = React.forwardRef(({ className, ...props }, ref) => (
  <caption
    ref={ref}
    className={cn("mt-4 text-sm text-muted-foreground", className)}
    {...props} />
))
TableCaption.displayName = "TableCaption"

export {
  useScrollFade,
  Table,
  TableHeader,
  TableBody,
  TableFooter,
  TableHead,
  TableRow,
  TableCell,
  TableCaption,
}
