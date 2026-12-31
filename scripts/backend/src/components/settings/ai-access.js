import { useEffect, useRef, useState } from "react";

import { Box } from "@/components/box";
import { CopyValueBox } from "@/components/copy-value-box";
import { Heading } from "@/components/heading";
import { AIAppLogo } from "@/components/icons/ai-app-logo";
import { NewTabNote } from "@/components/new-tab-note";
import { Panel } from "@/components/panel";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { showToast, showToastError } from "@/lib/toast";
import apiRequest from "@wordpress/api-fetch";
import { __, sprintf } from "@wordpress/i18n";
import { CheckCircle, ExternalLink, Info, Loader2 } from "lucide-react";

const SHOWN_APPS = 3;

const request = (args = {}) =>
  apiRequest({
    path: `${eventkoi_params.api}/ai-access`,
    headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
    ...args,
  });

// Claude Code adds the name the person gave the connection. Leave that out.
const nameOf = (app) => app.name.replace(/ \([^)]*\)$/, "");
const keyOf = (app) => `${app.userId}-${app.id}`;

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
      <Switch
        id={id}
        checked={checked}
        disabled={disabled}
        onCheckedChange={onChange}
        aria-describedby={`${id}-about`}
      />
      <div className="grid gap-1">
        <Label htmlFor={id} className="cursor-pointer">
          {label}
        </Label>
        <div id={`${id}-about`} className="text-sm text-muted-foreground">
          {description}
        </div>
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

function ProblemNotice({ problem }) {
  if (problem === "permalinks") {
    return (
      <Notice url="options-permalink.php" action={__("Open permalinks", "eventkoi-lite")}>
        {__("AI apps cannot connect while permalinks are set to Plain. Choose any other option.", "eventkoi-lite")}
      </Notice>
    );
  }

  return (
    <Notice>
      {problem === "token"
        ? __("AI apps cannot sign in, because your server removes the Authorization header. Ask your host to let it through.", "eventkoi-lite")
        : __("AI apps cannot reach this site. A security plugin or your host may be blocking the WordPress REST API.", "eventkoi-lite")}
    </Notice>
  );
}

function Step({ number, title, children }) {
  return (
    <li className="m-0 flex gap-3">
      <span
        aria-hidden="true"
        className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-medium"
      >
        {number}
      </span>
      <div className="grid min-w-0 flex-1 gap-2 pt-0.5 text-sm">
        <span className="font-medium">{title}</span>
        {children}
      </div>
    </li>
  );
}

function OpenButton({ url, children }) {
  return (
    <Button asChild variant="outline" size="sm" className="w-fit">
      <a href={url} target="_blank" rel="noopener noreferrer" className="no-underline">
        {children}
        <ExternalLink aria-hidden="true" className="ms-2 h-4 w-4" />
        <NewTabNote />
      </a>
    </Button>
  );
}

function Steps({ children, note }) {
  return (
    <div className="grid gap-5">
      <ol className="m-0 grid list-none gap-5 p-0">{children}</ol>
      {note && <p className="m-0 text-sm text-muted-foreground">{note}</p>}
    </div>
  );
}

function AppTab({ value, name }) {
  return (
    <TabsTrigger value={value} className="group h-auto gap-2 px-2 py-2">
      <AIAppLogo name={name} className="hidden h-4 w-4 group-data-[state=active]:text-current min-[480px]:block" />
      {name}
    </TabsTrigger>
  );
}

function SetupSteps({ access }) {
  const hint = "text-muted-foreground";
  const offline = (
    <Notice>
      {__("This app can only connect to a site that is on the internet and uses HTTPS. This one is not.", "eventkoi-lite")}
    </Notice>
  );
  const address = (
    <Step number={1} title={__("Copy this address", "eventkoi-lite")}>
      <CopyValueBox wrap value={access.url} label={__("Connection address", "eventkoi-lite")} />
    </Step>
  );

  return (
    <Tabs defaultValue={access.online ? "claude" : "code"} className="grid gap-5">
      <TabsList className="grid h-auto w-full grid-cols-3">
        <AppTab value="claude" name="Claude" />
        <AppTab value="chatgpt" name="ChatGPT" />
        <AppTab value="code" name="Claude Code" />
      </TabsList>
      <TabsContent value="claude" className="mt-0">
        {!access.online && offline}
        {access.online && (
          <Steps note={__("On a Claude Team or Enterprise plan, an owner has to add it first.", "eventkoi-lite")}>
            {address}
            <Step number={2} title={__("Add it to Claude", "eventkoi-lite")}>
              <span className={hint}>
                {__("Click Add, then Add custom connector. Name it EventKoi and paste the address.", "eventkoi-lite")}
              </span>
              <OpenButton url="https://claude.ai/customize/connectors">{__("Open Claude", "eventkoi-lite")}</OpenButton>
            </Step>
            <Step number={3} title={__("Click Connect in Claude, then Allow", "eventkoi-lite")} />
          </Steps>
        )}
      </TabsContent>
      <TabsContent value="chatgpt" className="mt-0">
        {!access.online && offline}
        {access.online && (
          <Steps note={__("ChatGPT only offers this on its Business, Enterprise and Edu plans.", "eventkoi-lite")}>
            {address}
            <Step number={2} title={__("Add it to ChatGPT", "eventkoi-lite")}>
              <span className={hint}>
                {__("Click the plus button, then Add custom MCP server. Name it EventKoi, paste the address and choose OAuth.", "eventkoi-lite")}
              </span>
              <OpenButton url="https://chatgpt.com/plugins">{__("Open ChatGPT", "eventkoi-lite")}</OpenButton>
            </Step>
            <Step number={3} title={__("Create it, then click Allow", "eventkoi-lite")} />
          </Steps>
        )}
      </TabsContent>
      <TabsContent value="code" className="mt-0">
        <Steps>
          <Step number={1} title={__("Run this in your terminal", "eventkoi-lite")}>
            <CopyValueBox
              wrap
              value={`claude mcp add --transport http eventkoi ${access.url}`}
              label={__("Command", "eventkoi-lite")}
            />
          </Step>
          <Step number={2} title={__("Sign in from Claude Code", "eventkoi-lite")}>
            <span className={hint}>{__("Type /mcp, pick eventkoi and choose to sign in.", "eventkoi-lite")}</span>
          </Step>
          <Step number={3} title={__("Click Allow in your browser", "eventkoi-lite")} />
        </Steps>
      </TabsContent>
    </Tabs>
  );
}

function SetupDialog({ access, problem, open, onOpenChange, onRefresh }) {
  const known = useRef(null);
  const connections = access.connections;
  if (!open) known.current = null;
  if (open && !known.current) known.current = new Set(connections.map(keyOf));
  const added = open ? connections.find((app) => !known.current.has(keyOf(app))) : null;
  const waiting = open && !added && problem === "";

  useEffect(() => {
    if (!waiting) return undefined;
    const timer = setInterval(() => !document.hidden && onRefresh(), 3000);
    return () => clearInterval(timer);
  }, [waiting, onRefresh]);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="gap-5 sm:max-w-xl">
        <DialogHeader>
          {added && <AIAppLogo name={added.name} className="mb-2 h-10 w-10" />}
          <DialogTitle>
            {added
              ? /* translators: %s: app name. */
                sprintf(__("%s is connected", "eventkoi-lite"), nameOf(added))
              : __("Connect an app", "eventkoi-lite")}
          </DialogTitle>
          <DialogDescription>
            {added
              ? __("Try asking it to create a draft event for next Friday at 6pm.", "eventkoi-lite")
              : __("Choose the AI app you use.", "eventkoi-lite")}
          </DialogDescription>
        </DialogHeader>
        {!added && problem === null && (
          <div className="flex items-center gap-2 text-sm text-muted-foreground">
            <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin" />
            {__("Checking your site...", "eventkoi-lite")}
          </div>
        )}
        {!added && problem && <ProblemNotice problem={problem} />}
        {!added && problem === "" && <SetupSteps access={access} />}
        <div className="flex min-h-10 flex-wrap items-center justify-between gap-3">
          <div role="status" className="flex items-center gap-2 text-sm text-muted-foreground">
            {waiting && (
              <>
                <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin" />
                {__("Waiting for you to click Allow", "eventkoi-lite")}
              </>
            )}
            {added && (
              <>
                <CheckCircle aria-hidden="true" className="h-4 w-4 text-green-700" />
                {__("Connected", "eventkoi-lite")}
              </>
            )}
          </div>
          <Button type="button" variant={added ? "default" : "outline"} onClick={() => onOpenChange(false)}>
            {added ? __("Done", "eventkoi-lite") : __("Close", "eventkoi-lite")}
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  );
}

function ConnectedApps({ list, disabled, onDisconnect }) {
  const [all, setAll] = useState(false);
  const shown = all ? list : list.slice(0, SHOWN_APPS);

  return (
    <div className="grid gap-4">
      {shown.map((app) => (
        <div key={keyOf(app)} className="flex items-center justify-between gap-4">
          <AIAppLogo name={app.name} className="h-8 w-8" />
          <div className="grid min-w-0 flex-1 gap-1 text-sm">
            <span className="break-words font-medium">{nameOf(app)}</span>
            <span className="break-words text-muted-foreground">
              {/* translators: %s: name of the person who connected the app. */}
              {sprintf(__("Connected by %s", "eventkoi-lite"), app.user)}
              {". "}
              {app.used}
              {"."}
            </span>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            className="shrink-0"
            disabled={disabled}
            onClick={() => onDisconnect(app)}
            /* translators: %s: app name. */
            aria-label={sprintf(__("Disconnect %s", "eventkoi-lite"), nameOf(app))}
          >
            {__("Disconnect", "eventkoi-lite")}
          </Button>
        </div>
      ))}
      {list.length > shown.length && (
        <Button type="button" variant="link" className="h-auto w-fit p-0" onClick={() => setAll(true)}>
          {/* translators: %d: number of connected apps. */}
          {sprintf(__("Show all %d apps", "eventkoi-lite"), list.length)}
        </Button>
      )}
    </div>
  );
}

export function SettingsAIAccess() {
  const [access, setAccess] = useState(null);
  const [saving, setSaving] = useState(false);
  const [failed, setFailed] = useState(false);
  // null while it is being checked, empty when all is well.
  const [found, setFound] = useState(null);
  const [setup, setSetup] = useState(false);

  useEffect(() => {
    let active = true;
    request()
      .then((response) => active && setAccess(response))
      .catch(() => active && setFailed(true));
    return () => {
      active = false;
    };
  }, []);

  const options = access?.options ?? {};
  const connections = access?.connections ?? [];
  const enabled = !!options.enabled;
  // Apps that were connected when AI access was turned off.
  const paused = !enabled && access?.paused > 0;
  const url = access?.url;
  const problem = access && !access.permalinks ? "permalinks" : found;
  const locked = !access || saving;

  const refresh = useRef(() =>
    request()
      .then((response) => setAccess((now) => ({ ...now, connections: response.connections })))
      .catch(() => {})
  ).current;

  // Coming back from the AI app: show the new connection without a reload.
  useEffect(() => {
    if (!enabled) return undefined;
    window.addEventListener("focus", refresh);
    return () => window.removeEventListener("focus", refresh);
  }, [enabled, refresh]);

  useEffect(() => {
    let active = true;
    if (!enabled) setFound(null);
    // While AI access is still being turned on the address does not exist yet.
    if (enabled && url && !saving) findProblem(url).then((result) => active && setFound(result));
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
      if (message) showToast({ message });
      return true;
    } catch (error) {
      setAccess(before);
      showToastError(error?.message ?? __("Something went wrong.", "eventkoi-lite"));
      return false;
    } finally {
      setSaving(false);
    }
  };

  const save = (change) => send({ data: change }, __("Settings saved.", "eventkoi-lite"), change);
  const connect = async () => {
    if (enabled || (await send({ data: { enabled: true } }))) setSetup(true);
  };
  const turnOn = () => send({ data: { enabled: true } }, __("AI access is on.", "eventkoi-lite"));
  const turnOff = () => send({ data: { enabled: false } }, __("AI access is off.", "eventkoi-lite"));
  const disconnect = (app) =>
    send(
      { path: `${eventkoi_params.api}/ai-access/disconnect`, data: { user_id: app.userId, id: app.id } },
      /* translators: %s: app name. */
      sprintf(__("%s is disconnected.", "eventkoi-lite"), nameOf(app))
    );

  let buttonLabel = __("Connect an app", "eventkoi-lite");
  if (paused) buttonLabel = __("Turn on", "eventkoi-lite");
  else if (connections.length > 0) buttonLabel = __("Connect another app", "eventkoi-lite");

  return (
    <Box>
      <div className="grid w-full">
        <Panel variant="header" className="gap-1">
          <div className="flex items-center gap-3">
            <Heading level={3}>{__("AI access", "eventkoi-lite")}</Heading>
            {connections.length === 0 && (
              <span className="flex items-center gap-2">
                <AIAppLogo name="Claude" className="h-5 w-5" />
                <AIAppLogo name="ChatGPT" className="h-5 w-5" />
              </span>
            )}
            {enabled && connections.length > 0 && !problem && (
              <span className="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">
                <CheckCircle className="h-3 w-3" aria-hidden="true" />
                {__("Connected", "eventkoi-lite")}
              </span>
            )}
          </div>
          <p className="m-0 text-sm text-muted-foreground">
            {__("Create and manage your events by chatting with Claude or ChatGPT.", "eventkoi-lite")}
          </p>
        </Panel>
        <Panel className="gap-8 pt-2">
          {failed && (
            <Notice>{__("AI access could not be loaded. Reload the page to try again.", "eventkoi-lite")}</Notice>
          )}
          {enabled && problem && <ProblemNotice problem={problem} />}
          {enabled && connections.length > 0 && (
            <ConnectedApps list={connections} disabled={saving} onDisconnect={disconnect} />
          )}
          {enabled && (
            <div className="grid gap-6">
              <AccessSwitch
                id="ek-ai-write"
                label={__("Let apps make changes", "eventkoi-lite")}
                description={__(
                  "Add and edit events, calendars, tickets and settings. New events start as drafts.",
                  "eventkoi-lite"
                )}
                checked={!!options.write}
                disabled={locked}
                onChange={(write) => save(write ? { write } : { write, sensitive: false })}
              />
              <AccessSwitch
                id="ek-ai-people"
                label={__("Let apps see customer details", "eventkoi-lite")}
                description={__("Names, emails, answers and orders are sent to the AI app when you ask about them.", "eventkoi-lite")}
                checked={!!options.people}
                disabled={locked}
                onChange={(people) => save({ people })}
              />
              <AccessSwitch
                id="ek-ai-sensitive"
                label={__("Let apps take sensitive actions", "eventkoi-lite")}
                description={
                  options.write
                    ? __(
                        "Archive orders, delete for good, email customers and change email settings. Apps are told to ask you first, so only connect apps you trust.",
                        "eventkoi-lite"
                      )
                    : __("Turn on \"Let apps make changes\" first.", "eventkoi-lite")
                }
                checked={!!options.sensitive}
                disabled={locked || !options.write}
                onChange={(sensitive) => save({ sensitive })}
              />
            </div>
          )}
          {paused && (
            <p className="m-0 text-sm">
              {__("AI access is off. Turn it on and the apps you connected before will work again.", "eventkoi-lite")}
            </p>
          )}
          <div className="flex flex-wrap gap-2">
            <Button id="ek-ai-connect" type="button" className="min-w-40" disabled={locked} onClick={paused ? turnOn : connect}>
              {buttonLabel}
            </Button>
            {enabled && (
              <Button id="ek-ai-off" type="button" variant="secondary" disabled={locked} onClick={turnOff}>
                {__("Turn off", "eventkoi-lite")}
              </Button>
            )}
          </div>
        </Panel>
      </div>
      {access && (
        <SetupDialog
          access={access}
          problem={problem}
          open={setup}
          onOpenChange={setSetup}
          onRefresh={refresh}
        />
      )}
    </Box>
  );
}
