import { useEffect, useState } from "react";

import { Box } from "@/components/box";
import { CopyValueBox } from "@/components/copy-value-box";
import { Heading } from "@/components/heading";
import { NewTabNote } from "@/components/new-tab-note";
import { Panel } from "@/components/panel";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { showToast, showToastError } from "@/lib/toast";
import apiRequest from "@wordpress/api-fetch";
import { __ } from "@wordpress/i18n";
import { Info } from "lucide-react";

const request = (args = {}) =>
  apiRequest({
    path: `${eventkoi_params.api}/ai-access`,
    headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
    ...args,
  });

function Notice({ children, url, action }) {
  return (
    <Alert className="flex flex-wrap items-center gap-x-4 gap-y-3 bg-gray-50 border-border">
      <div className="shrink-0">
        <Info aria-hidden="true" className="h-4 w-4 text-muted-foreground" />
      </div>
      <AlertDescription className="flex-1 basis-[200px]">{children}</AlertDescription>
      {url && (
        <Button asChild variant="outline" size="sm" className="shrink-0">
          <a href={url} target="_blank" rel="noopener noreferrer" className="no-underline">
            {action}
            <NewTabNote />
          </a>
        </Button>
      )}
    </Alert>
  );
}

function AccessSwitch({ id, label, description, checked, disabled, onChange }) {
  return (
    <div className="flex items-start gap-3">
      <Switch id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
      <div className="grid gap-1">
        <Label htmlFor={id} className="cursor-pointer">
          {label}
        </Label>
        <div className="text-sm text-muted-foreground">{description}</div>
      </div>
    </div>
  );
}

export function SettingsAIAccess() {
  const [access, setAccess] = useState(null);
  const [saving, setSaving] = useState(false);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    request()
      .then((response) => active && setAccess(response))
      .catch(() => active && setFailed(true));
    return () => {
      active = false;
    };
  }, []);

  const save = async (change) => {
    const before = access;
    setSaving(true);
    setAccess({ ...access, options: { ...access.options, ...change } });
    try {
      setAccess(await request({ method: "POST", data: change }));
      showToast({ message: __("Settings saved.", "eventkoi-lite") });
    } catch (error) {
      setAccess(before);
      showToastError(error?.message ?? __("Something went wrong.", "eventkoi-lite"));
    } finally {
      setSaving(false);
    }
  };

  const options = access?.options ?? {};
  const locked = !access || saving || (!access.supported && !options.enabled);

  return (
    <Box>
      <div className="grid w-full">
        <Panel variant="header" className="gap-1">
          <Heading level={3}>{__("AI access", "eventkoi-lite")}</Heading>
        </Panel>
        <Panel className="gap-6 pt-2">
          <p className="text-sm text-muted-foreground">
            {__(
              "Connect an AI app such as Claude or ChatGPT and manage your events by chatting with it. It signs in as a WordPress user and can only do what that user is allowed to do.",
              "eventkoi-lite"
            )}
          </p>

          {failed && (
            <Notice>{__("AI access could not be loaded. Reload the page to try again.", "eventkoi-lite")}</Notice>
          )}
          {access && !access.supported && (
            <Notice>{__("AI access needs WordPress 6.9 or newer.", "eventkoi-lite")}</Notice>
          )}

          <AccessSwitch
            id="ek-ai-enabled"
            label={__("Let AI apps connect", "eventkoi-lite")}
            description={__("They can look at events, calendars, tickets and sales totals.", "eventkoi-lite")}
            checked={!!options.enabled}
            disabled={locked}
            onChange={(enabled) => save({ enabled })}
          />

          {options.enabled && (
            <>
              <AccessSwitch
                id="ek-ai-write"
                label={__("Allow changes", "eventkoi-lite")}
                description={__(
                  "They can create and edit events, calendars, tickets and settings. New events start as drafts unless you ask to publish.",
                  "eventkoi-lite"
                )}
                checked={!!options.write}
                disabled={locked}
                onChange={(write) => save(write ? { write } : { write, sensitive: false })}
              />
              <AccessSwitch
                id="ek-ai-people"
                label={__("Share attendee and customer details", "eventkoi-lite")}
                description={__(
                  "They can see names, emails, answers and orders. This information goes to the AI app you connect.",
                  "eventkoi-lite"
                )}
                checked={!!options.people}
                disabled={locked}
                onChange={(people) => save({ people })}
              />
              <AccessSwitch
                id="ek-ai-sensitive"
                label={__("Allow sensitive actions", "eventkoi-lite")}
                description={__(
                  "Permanent deletes, archiving orders, email settings and customer emails. The AI app is told to ask you first, so only turn this on for an app you trust. Needs Allow changes.",
                  "eventkoi-lite"
                )}
                checked={!!options.sensitive}
                disabled={locked || !options.write}
                onChange={(sensitive) => save({ sensitive })}
              />

              {access.supported && !access.adapter && (
                <Notice url={access.installUrl} action={__("Get the plugin", "eventkoi-lite")}>
                  {__("One more step: install and activate the free MCP Adapter plugin from WordPress.", "eventkoi-lite")}
                </Notice>
              )}
              {access.supported && access.adapter && !access.passwords && (
                <Notice>
                  {__("AI apps sign in with an application password, which WordPress only offers on sites with HTTPS.", "eventkoi-lite")}
                </Notice>
              )}
              {access.supported && access.adapter && access.passwords && (
                <div className="grid gap-2">
                  <Label>{__("Connection address", "eventkoi-lite")}</Label>
                  <CopyValueBox value={access.url} label={__("Connection address", "eventkoi-lite")} />
                  <p className="text-sm text-muted-foreground">
                    {__(
                      "Add this address to your AI app. Sign in with your WordPress username and an application password from your profile.",
                      "eventkoi-lite"
                    )}{" "}
                    <a href={access.profileUrl} target="_blank" rel="noopener noreferrer" className="underline">
                      {__("Create an application password", "eventkoi-lite")}
                      <NewTabNote />
                    </a>
                  </p>
                </div>
              )}
            </>
          )}
        </Panel>
      </div>
    </Box>
  );
}
