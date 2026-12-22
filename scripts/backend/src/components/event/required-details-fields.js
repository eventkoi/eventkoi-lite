import { __ } from "@wordpress/i18n";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";

/**
 * On/off switch for asking who each person is, with the required fields under
 * it. The mode is what gets saved: off, optional (asked, name not required) or
 * required (name required).
 */
export function RequiredDetailsFields({
  idPrefix,
  label,
  description,
  mode,
  emailRequired,
  onChange,
}) {
  const enabled = mode === "optional" || mode === "required";
  const toggleId = `${idPrefix}-details`;
  const nameId = `${idPrefix}-name-required`;
  const emailId = `${idPrefix}-email-required`;
  const legendId = `${idPrefix}-required-label`;

  return (
    <div className="flex items-start gap-4">
      <Switch
        id={toggleId}
        checked={enabled}
        onCheckedChange={(value) => onChange(value ? "optional" : "off", false)}
        className="mt-[1px]"
      />
      <div className="grid gap-4">
        <div className="space-y-1">
          <Label className="font-semibold" htmlFor={toggleId}>
            {label}
          </Label>
          <p className="text-sm text-muted-foreground">{description}</p>
        </div>
        {enabled && (
          <div role="group" aria-labelledby={legendId} className="grid gap-3">
            <p id={legendId} className="text-sm font-medium">
              {__("Check which fields are required", "eventkoi-lite")}
            </p>
            <div className="flex items-center gap-2">
              <Checkbox
                id={nameId}
                checked={mode === "required"}
                onCheckedChange={(value) =>
                  onChange(value === true ? "required" : "optional", !!emailRequired)
                }
              />
              <Label htmlFor={nameId} className="font-normal cursor-pointer">
                {__("Attendee name", "eventkoi-lite")}
              </Label>
            </div>
            <div className="flex items-center gap-2">
              <Checkbox
                id={emailId}
                checked={!!emailRequired}
                onCheckedChange={(value) => onChange(mode, value === true)}
              />
              <Label htmlFor={emailId} className="font-normal cursor-pointer">
                {__("Attendee email address", "eventkoi-lite")}
              </Label>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
