import { useEffect, useState } from "react";

import { Box } from "@/components/box";
import { CopyValueBox } from "@/components/copy-value-box";
import { Heading } from "@/components/heading";
import { NewTabNote } from "@/components/new-tab-note";
import { Panel } from "@/components/panel";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from "@/components/ui/collapsible";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { showToast, showToastError } from "@/lib/toast";
import apiRequest from "@wordpress/api-fetch";
import { __, sprintf } from "@wordpress/i18n";
import { ChevronDown, Info } from "lucide-react";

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

// What an AI app sees when it reaches this site: a request to sign in, sent
// after our token got through. Anything else means something is in the way.
const findProblem = async (url) => {
  try {
    const response = await fetch(url, {
      method: "POST",
      credentials: "omit",
      cache: "no-store",
      headers: { Authorization: "Bearer ekai_check", "Content-Type": "application/json" },
      body: "{}",
    });
    const answer = await response.json();
    if (response.status !== 401 || typeof answer.token_received !== "boolean") return "blocked";
    return answer.token_received ? "" : "token";
  } catch {
    return "blocked";
  }
};

function OpenLink({ url, children }) {
  return (
    <a href={url} target="_blank" rel="noopener noreferrer" className="underline">
      {children}
      <NewTabNote />
    </a>
  );
}

function Steps({ children }) {
  return (
    <ol className="m-0 grid list-decimal gap-4 ps-5 text-sm marker:font-medium [&>li]:m-0 [&>li]:ps-1">
      {children}
    </ol>
  );
}

function ConnectSteps({ access }) {
  const allow = __("Log in to this site if asked, then click Allow. That's it.", "eventkoi-lite");
  const address = (
    <li>
      <div className="grid gap-2">
        {__("Copy this address.", "eventkoi-lite")}
        <CopyValueBox value={access.url} label={__("Connection address", "eventkoi-lite")} />
      </div>
    </li>
  );

  return (
    <div className="grid gap-3">
      <Heading level={4}>{__("Connect your AI app", "eventkoi-lite")}</Heading>
      <Tabs defaultValue={access.online ? "claude" : "code"} className="grid gap-3">
        <TabsList className="w-fit max-w-full">
          <TabsTrigger value="claude">Claude</TabsTrigger>
          <TabsTrigger value="chatgpt">ChatGPT</TabsTrigger>
          <TabsTrigger value="code">Claude Code</TabsTrigger>
        </TabsList>
        {!access.online && (
          <TabsContent value="claude" className="mt-0">
            <Notice>
              {__("Claude can only connect to a site that is on the internet and uses HTTPS. This one is not.", "eventkoi-lite")}
            </Notice>
          </TabsContent>
        )}
        {!access.online && (
          <TabsContent value="chatgpt" className="mt-0">
            <Notice>
              {__("ChatGPT can only connect to a site that is on the internet and uses HTTPS. This one is not.", "eventkoi-lite")}
            </Notice>
          </TabsContent>
        )}
        {access.online && (
          <TabsContent value="claude" className="mt-0 grid gap-4">
            <Steps>
              {address}
              <li>
                <OpenLink url="https://claude.ai/customize/connectors">
                  {__("Open your Claude connectors", "eventkoi-lite")}
                </OpenLink>
                {". "}
                {__("Click Add, then Add custom connector, and paste the address.", "eventkoi-lite")}
              </li>
              <li>
                {__("Click Connect in Claude.", "eventkoi-lite")} {allow}
              </li>
            </Steps>
            <p className="text-sm text-muted-foreground">
              {__("On a Claude Team or Enterprise plan, an owner has to add it first.", "eventkoi-lite")}
            </p>
          </TabsContent>
        )}
        {access.online && (
          <TabsContent value="chatgpt" className="mt-0 grid gap-4">
            <Steps>
              {address}
              <li>
                <OpenLink url="https://chatgpt.com/plugins">{__("Open ChatGPT plugins", "eventkoi-lite")}</OpenLink>
                {". "}
                {__("Click the plus button, then Add custom MCP server.", "eventkoi-lite")}
              </li>
              <li>
                {__("Paste the address as the Server URL, choose OAuth, and create it.", "eventkoi-lite")} {allow}
              </li>
            </Steps>
            <p className="text-sm text-muted-foreground">
              {__("ChatGPT only offers this on its Business, Enterprise and Edu plans.", "eventkoi-lite")}
            </p>
          </TabsContent>
        )}
        <TabsContent value="code" className="mt-0">
          <Steps>
            <li>
              <div className="grid gap-2">
                {__("Run this in your terminal.", "eventkoi-lite")}
                <CopyValueBox
                  value={`claude mcp add --transport http eventkoi ${access.url}`}
                  label={__("Command", "eventkoi-lite")}
                />
              </div>
            </li>
            <li>{__("Start Claude Code, type /mcp, pick eventkoi and choose to sign in.", "eventkoi-lite")}</li>
            <li>{allow}</li>
          </Steps>
        </TabsContent>
      </Tabs>
    </div>
  );
}

function Connections({ list, disabled, onDisconnect }) {
  return (
    <div className="grid gap-3">
      <Heading level={4}>{__("Connected apps", "eventkoi-lite")}</Heading>
      {list.map((item) => (
        <div key={`${item.userId}-${item.id}`} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
          <div className="grid min-w-0 gap-1 text-sm">
            <span className="break-words font-medium">{item.name}</span>
            <span className="break-words text-muted-foreground">
              {/* translators: %s: name of the person who connected the app. */}
              {sprintf(__("Works as %s", "eventkoi-lite"), item.user)}
              {". "}
              {item.used}
              {"."}
            </span>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={disabled}
            onClick={() => onDisconnect(item)}
            /* translators: %s: app name. */
            aria-label={sprintf(__("Disconnect %s", "eventkoi-lite"), item.name)}
          >
            {__("Disconnect", "eventkoi-lite")}
          </Button>
        </div>
      ))}
    </div>
  );
}

export function SettingsAIAccess() {
  const [access, setAccess] = useState(null);
  const [saving, setSaving] = useState(false);
  const [failed, setFailed] = useState(false);
  const [problem, setProblem] = useState("");
  const [adding, setAdding] = useState(false);

  useEffect(() => {
    let active = true;
    request()
      .then((response) => active && setAccess(response))
      .catch(() => active && setFailed(true));
    return () => {
      active = false;
    };
  }, []);

  const enabled = !!access?.options?.enabled;
  const url = access?.url;

  // Coming back from the AI app: show the new connection without a reload.
  useEffect(() => {
    if (!enabled) return undefined;
    const refresh = () =>
      request()
        .then((response) => setAccess((now) => ({ ...now, connections: response.connections })))
        .catch(() => {});
    window.addEventListener("focus", refresh);
    return () => window.removeEventListener("focus", refresh);
  }, [enabled]);

  useEffect(() => {
    let active = true;
    if (!enabled) setProblem("");
    // While the switch is still being saved the address does not exist yet.
    if (enabled && url && !saving) findProblem(url).then((found) => active && setProblem(found));
    return () => {
      active = false;
    };
  }, [enabled, url, saving]);

  const send = async (args, message, change = {}) => {
    const before = access;
    setSaving(true);
    setAccess({ ...access, options: { ...access.options, ...change } });
    try {
      setAccess(await request({ method: "POST", ...args }));
      showToast({ message });
    } catch (error) {
      setAccess(before);
      showToastError(error?.message ?? __("Something went wrong.", "eventkoi-lite"));
    } finally {
      setSaving(false);
    }
  };

  const save = (change) => send({ data: change }, __("Settings saved.", "eventkoi-lite"), change);
  const disconnect = (item) =>
    send(
      { path: `${eventkoi_params.api}/ai-access/disconnect`, data: { user_id: item.userId, id: item.id } },
      __("Disconnected.", "eventkoi-lite")
    );

  const options = access?.options ?? {};
  const connections = access?.connections ?? [];
  const summary =
    [
      options.write && __("Make changes", "eventkoi-lite"),
      options.people && __("See customer details", "eventkoi-lite"),
      options.write && options.sensitive && __("Sensitive actions", "eventkoi-lite"),
    ]
      .filter(Boolean)
      .join(", ") || __("Only look", "eventkoi-lite");
  const locked = !access || saving;

  return (
    <Box>
      <div className="grid w-full">
        <Panel variant="header" className="gap-1">
          <Heading level={3}>{__("AI access", "eventkoi-lite")}</Heading>
        </Panel>
        <Panel className="gap-6 pt-2">
          <p className="text-sm text-muted-foreground">
            {__(
              "Manage your events by chatting with an AI app such as Claude or ChatGPT.",
              "eventkoi-lite"
            )}
          </p>

          {failed && (
            <Notice>{__("AI access could not be loaded. Reload the page to try again.", "eventkoi-lite")}</Notice>
          )}

          <AccessSwitch
            id="ek-ai-enabled"
            label={__("Let AI apps connect", "eventkoi-lite")}
            description={__("They can see events, calendars, tickets and sales totals.", "eventkoi-lite")}
            checked={!!options.enabled}
            disabled={locked}
            onChange={(enabled) => save({ enabled })}
          />

          {options.enabled && (
            <>
              {!access.permalinks && (
                <Notice url="options-permalink.php" action={__("Open permalinks", "eventkoi-lite")}>
                  {__("AI apps cannot connect while permalinks are set to Plain. Choose any other option.", "eventkoi-lite")}
                </Notice>
              )}
              {access.permalinks && problem === "blocked" && (
                <Notice>
                  {__("AI apps cannot reach this site. A security plugin or your host may be blocking the WordPress REST API.", "eventkoi-lite")}
                </Notice>
              )}
              {access.permalinks && problem === "token" && (
                <Notice>
                  {__("AI apps cannot sign in, because your server removes the Authorization header. Ask your host to let it through.", "eventkoi-lite")}
                </Notice>
              )}
              {connections.length > 0 && (
                <Connections list={connections} disabled={saving} onDisconnect={disconnect} />
              )}
              {access.permalinks && !problem && (connections.length === 0 || adding) && (
                <ConnectSteps access={access} />
              )}
              {access.permalinks && !problem && connections.length > 0 && !adding && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="w-fit"
                  onClick={() => setAdding(true)}
                >
                  {__("Connect another app", "eventkoi-lite")}
                </Button>
              )}

              <Collapsible className="grid">
                <CollapsibleTrigger
                  id="ek-ai-more"
                  className="group flex w-full cursor-pointer items-center justify-between gap-4 rounded-md border-0 bg-transparent p-0 text-start focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                >
                  <span className="grid gap-1">
                    <span className="text-base font-medium tracking-tight text-foreground">
                      {__("What AI apps can do", "eventkoi-lite")}
                    </span>
                    <span className="text-sm text-muted-foreground">{summary}</span>
                  </span>
                  <ChevronDown
                    aria-hidden="true"
                    className="h-4 w-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                  />
                </CollapsibleTrigger>
                <CollapsibleContent className="grid gap-6 pt-6 data-[state=closed]:hidden">
                  <AccessSwitch
                    id="ek-ai-write"
                    label={__("Allow changes", "eventkoi-lite")}
                    description={__(
                      "Create and edit events, calendars, tickets and settings. New events start as drafts.",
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
                      "Names, emails, answers and orders are sent to the AI app.",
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
                      "Permanent deletes, archiving orders, email settings and customer emails. The app is told to ask you first. Only for apps you trust.",
                      "eventkoi-lite"
                    )}
                    checked={!!options.sensitive}
                    disabled={locked || !options.write}
                    onChange={(sensitive) => save({ sensitive })}
                  />
                </CollapsibleContent>
              </Collapsible>
            </>
          )}
        </Panel>
      </div>
    </Box>
  );
}
