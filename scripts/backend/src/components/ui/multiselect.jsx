"use client";

import { X } from "lucide-react";
import * as React from "react";

import { Badge } from "@/components/ui/badge";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/ui/command";
import { Input } from "@/components/ui/input";
import {
  Popover,
  PopoverAnchor,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";
import { cn } from "@/lib/utils";

export function MultiSelect({
  options,
  placeholder,
  noItems,
  value,
  onSelectionChange,
  searchPlaceholder = "Search items...",
  disabled = false,
  inputClassName = "",
}) {
  const inputRef = React.useRef(null);
  const [open, setOpen] = React.useState(false);
  const [selected, setSelected] = React.useState(value ?? []);
  const [inputValue, setInputValue] = React.useState("");

  const handleUnselect = React.useCallback(
    (option) => {
      if (disabled) return;
      setSelected((prev) => prev.filter((s) => s.id !== option.id));
    },
    [disabled]
  );

  const handleKeyDown = React.useCallback(
    (e) => {
      if (disabled) return;
      const input = inputRef.current;
      if (input) {
        if (
          (e.key === "Delete" || e.key === "Backspace") &&
          input.value === ""
        ) {
          setSelected((prev) => {
            const newSelected = [...prev];
            newSelected.pop();
            return newSelected;
          });
        }
        if (e.key === "Escape") {
          input.blur();
        }
      }
    },
    [disabled]
  );

  const selectables = options.filter(
    (option) => !selected.some((item) => option.id === item.id)
  );

  React.useEffect(() => {
    onSelectionChange(selected);
  }, [selected]);

  React.useEffect(() => {
    if (!Array.isArray(value)) return;

    const merged = value.map((v) => {
      if (!v.name) {
        const match = options.find((o) => o.id === v.id);
        return match ?? v;
      }
      return v;
    });

    // A parent that stores what onSelectionChange hands it passes a new
    // array back on every render. Without this check that array would be
    // copied into state, reported back, and so on forever, which stalls
    // React and freezes navigation.
    setSelected((prev) => {
      const same =
        prev.length === merged.length &&
        prev.every((item, index) => item.id === merged[index]?.id && item.name === merged[index]?.name);
      return same ? prev : merged;
    });
  }, [value, options]);

  const handleOpenChange = (nextOpen) => {
    if (disabled) return;
    setOpen(nextOpen);
  };

  // The chips sit inside the box and wrap onto more lines, with the search
  // field after the last one, so every pick stays visible on a phone and the
  // box grows instead of scrolling sideways over the help text below it.
  return (
    <Popover open={disabled ? false : open} onOpenChange={handleOpenChange}>
      <PopoverAnchor asChild>
        <div
          className={cn(
            "group relative flex min-h-10 w-full flex-wrap items-center gap-1.5 rounded-md border border-input px-3 py-[5px] cursor-text ring-offset-background focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2",
            disabled && "opacity-50 cursor-default"
          )}
          aria-disabled={disabled}
          onMouseDown={(e) => {
            if (disabled || e.target !== e.currentTarget) return;
            e.preventDefault();
            inputRef.current?.focus();
            setOpen(true);
          }}
        >
          {selected.map((option) => (
            <Badge
              key={`option-${option.id}`}
              variant="secondary"
              className="min-w-0 max-w-full text-sm text-foreground font-normal rounded"
            >
              <span className="truncate" title={option.name}>
                {option.name}
              </span>
              {!disabled && (
                <button
                  type="button"
                  className="ml-1 shrink-0 rounded-full outline-none ring-offset-background focus:ring-2 focus:ring-ring focus:ring-offset-2"
                  onKeyDown={(e) =>
                    e.key === "Enter" && handleUnselect(option)
                  }
                  onMouseDown={(e) => {
                    e.preventDefault();
                    e.stopPropagation();
                  }}
                  onClick={() => handleUnselect(option)}
                  aria-label={`Remove ${option.name}`}
                >
                  <X aria-hidden="true" className="h-3.5 w-3.5 text-muted-foreground hover:text-foreground" />
                </button>
              )}
            </Badge>
          ))}

          <PopoverTrigger asChild>
            <Input
              ref={inputRef}
              value={
                inputValue ? inputValue : selected.length > 0 ? "" : placeholder
              }
              onChange={(e) => setInputValue(e.target.value)}
              placeholder={placeholder}
              aria-label={placeholder}
              className={cn(
                "h-7 min-w-[2.5rem] flex-1 basis-10 p-0 text-left leading-none bg-transparent outline-none border-none shadow-none focus:shadow-none focus-visible:ring-0 focus-visible:ring-offset-0 text-muted-foreground",
                inputClassName
              )}
              aria-expanded={open}
              onKeyDown={handleKeyDown}
              disabled={disabled}
            />
          </PopoverTrigger>
        </div>
      </PopoverAnchor>
      <PopoverContent
        align="start"
        className="w-[--radix-popover-trigger-width] min-w-[min(280px,calc(100vw-24px))] max-h-[--radix-popover-content-available-height] p-0"
      >
        <Command>
          <CommandInput
            placeholder={searchPlaceholder}
            className="outline-none border-none focus:shadow-none px-0"
          />
          <CommandList>
            <CommandEmpty>
              <span className="text-muted-foreground">{noItems}</span>
            </CommandEmpty>
            <CommandGroup>
              {selectables.map((option) => (
                <CommandItem
                  key={option.id}
                  onMouseDown={(e) => {
                    e.preventDefault();
                    e.stopPropagation();
                  }}
                  onSelect={() => {
                    if (disabled) return;
                    setInputValue("");
                    setSelected((prev) => [...prev, option]);
                  }}
                  className="cursor-pointer"
                >
                  {/* The list applies px-2 to every row with !important, so
                      a padding on the row itself cannot carry the tree
                      depth. Indent the label instead. */}
                  <span
                    style={
                      option.depth
                        ? { paddingLeft: `${option.depth * 16}px` }
                        : undefined
                    }
                  >
                    {option.name}
                  </span>
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
