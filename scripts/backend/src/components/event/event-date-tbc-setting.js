import { __ } from "@wordpress/i18n";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { cn } from "@/lib/utils";

export function EventDateTBCSetting({ event, setEvent, className }) {
  return (
    <div className={cn("flex flex-col gap-4", className)}>
      <div className="flex items-start gap-3">
        <Switch
          id="tbc"
          checked={event?.tbc}
          onCheckedChange={(bool) =>
            setEvent((prevState) => ({
              ...prevState,
              tbc: bool,
            }))
          }
        />
        <div className="grid gap-1">
          <Label htmlFor="tbc" className="cursor-pointer">
            {__("Date and time not confirmed", "eventkoi-lite")}
          </Label>
          <p className="text-sm text-muted-foreground">
            {__(
              "Remove date and time. Show “to be confirmed” notification instead.",
              "eventkoi-lite",
            )}
          </p>
        </div>
      </div>

      {/* Only show when TBC is ON */}
      {event?.tbc && (
        <div className="grid gap-2 sm:ps-12">
          <Label htmlFor="tbc_note">{__("Notification", "eventkoi-lite")}</Label>
          <Input
            type="text"
            id="tbc_note"
            value={event?.tbc_note}
            placeholder={__("Date and time to be confirmed", "eventkoi-lite")}
            className="max-w-[360px]"
            onChange={(e) =>
              setEvent((prevState) => ({
                ...prevState,
                tbc_note: e.target.value,
              }))
            }
          />
        </div>
      )}
    </div>
  );
}
