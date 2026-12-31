import { __ } from "@wordpress/i18n";
import { CheckCheck, Copy } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";

/**
 * A read-only value with a Copy button. From the sm breakpoint up it is a
 * one-line field with the button inside it. On phones the whole value wraps
 * so none of it hides behind the button, which shrinks to an icon in the
 * corner. With `wrap` it looks like that at every size.
 */
export function CopyValueBox({
  value,
  label,
  className,
  inputClassName = "w-full",
  buttonClassName,
  disabled = false,
  wrap = false,
}) {
  const [copying, setCopying] = useState(false);
  const copy = () => {
    setCopying(true);
    navigator.clipboard.writeText(value);
    setTimeout(() => setCopying(false), 1200);
  };
  const copyLabel = copying ? __("Copied!", "eventkoi-lite") : __("Copy", "eventkoi-lite");
  const icon = copying ? (
    <CheckCheck aria-hidden="true" className="h-4 w-4" />
  ) : (
    <Copy aria-hidden="true" className="h-4 w-4" />
  );

  return (
    <>
      <div
        className={cn(
          "relative min-h-10 rounded-md border border-input bg-background ps-3 pe-11 py-2 text-sm break-all select-all",
          !wrap && "sm:hidden",
          disabled && "bg-secondary text-muted-foreground",
          className
        )}
        aria-label={label}
      >
        {value}
        <Button
          variant="secondary"
          type="button"
          className="absolute end-1 top-1 h-8 w-8 p-0 border-none cursor-pointer hover:bg-input"
          disabled={disabled}
          onClick={copy}
          aria-label={copyLabel}
          title={copyLabel}
        >
          {icon}
        </Button>
      </div>
      <div className={cn("relative hidden", !wrap && "sm:block", className)}>
        <Input
          type="text"
          aria-label={label}
          value={value}
          className={inputClassName}
          readOnly
          disabled={disabled}
        />
        <Button
          variant="secondary"
          type="button"
          className={cn(
            "absolute h-8 px-2 right-[5px] top-[4px] border-none cursor-pointer hover:bg-input",
            buttonClassName
          )}
          disabled={disabled}
          onClick={copy}
        >
          {copying ? (
            <CheckCheck aria-hidden="true" className="mr-2 h-4 w-4" />
          ) : (
            <Copy aria-hidden="true" className="mr-2 h-4 w-4" />
          )}
          {copyLabel}
        </Button>
      </div>
    </>
  );
}
