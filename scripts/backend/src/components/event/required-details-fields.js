import { __ } from "@wordpress/i18n";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";

export function RequiredDetailsFields({
  idPrefix,
  nameRequired,
  emailRequired,
  onNameRequiredChange,
  onEmailRequiredChange,
}) {
  const nameId = `${idPrefix}-name-required`;
  const emailId = `${idPrefix}-email-required`;

  return (
    <div className="grid gap-3">
      <div className="flex items-center gap-2">
        <Checkbox
          id={nameId}
          checked={!!nameRequired}
          onCheckedChange={(value) => onNameRequiredChange(value === true)}
        />
        <Label htmlFor={nameId} className="font-normal cursor-pointer">
          {__("Attendee name", "eventkoi-lite")}
        </Label>
      </div>
      <div className="flex items-center gap-2">
        <Checkbox
          id={emailId}
          checked={!!emailRequired}
          onCheckedChange={(value) => onEmailRequiredChange(value === true)}
        />
        <Label htmlFor={emailId} className="font-normal cursor-pointer">
          {__("Attendee email address", "eventkoi-lite")}
        </Label>
      </div>
    </div>
  );
}
