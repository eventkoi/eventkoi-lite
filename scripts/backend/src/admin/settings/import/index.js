import { NewTabNote } from "@/components/new-tab-note";
import { useState, useEffect, useCallback, useRef } from "react";
import { __, _n, sprintf } from "@wordpress/i18n";
import apiRequest from "@wordpress/api-fetch";
import { Link, useNavigate } from "react-router-dom";
import { Box } from "@/components/box";
import { Heading } from "@/components/heading";
import { Panel } from "@/components/panel";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { showToast, showToastError } from "@/lib/toast";
import { upgradeUrl } from "@/lib/upgrade-url";
import { Loader2, Download, ArrowRight, CalendarDays, FileSpreadsheet, Upload, Link2 } from "lucide-react";
import { CSVImportDialog } from "@/components/csv-import-dialog";
import { URLImportDialog } from "@/components/url-import-dialog";

const TEC_ICON_URL = `${eventkoi_params.plugin_url}templates/assets/tec-icon.png`;

export function SettingsImport() {
  const navigate = useNavigate();
  const icsFileRef = useRef(null);
  const [urlImportOpen, setUrlImportOpen] = useState(false);
  const [csvImportOpen, setCsvImportOpen] = useState(false);

  // TEC state.
  const [tecState, setTecState] = useState({
    loading: true,
    data: null,
    importing: false,
    result: null,
  });

  // ICS state.
  const [icsState, setIcsState] = useState({
    parsing: false,
    parsed: null,
    importing: false,
    result: null,
  });

  const detectTEC = useCallback(async () => {
    setTecState((s) => ({ ...s, loading: true }));
    try {
      const response = await apiRequest({
        path: `${eventkoi_params.api}/tec-import/detect`,
        method: "GET",
        headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
      });
      setTecState((s) => ({ ...s, loading: false, data: response }));
    } catch {
      setTecState((s) => ({ ...s, loading: false, data: null }));
    }
  }, []);

  useEffect(() => {
    detectTEC();
  }, [detectTEC]);

  // Events per request. A big site imports over several requests, so none of
  // them has to outlast the server's time limit.
  const TEC_BATCH = 20;

  const importTEC = async () => {
    setTecState((s) => ({ ...s, importing: true, result: null, progress: null }));

    const total = {
      imported: 0,
      skipped: 0,
      errors: 0,
      results: [],
      notice: "",
      non_default_ids: [],
      non_default_count: 0,
      recurring_flattened: 0,
    };
    const failed = [];
    let first = true;

    try {
      for (;;) {
        const response = await apiRequest({
          path: `${eventkoi_params.api}/tec-import/run`,
          method: "POST",
          data: { event_ids: [], import_images: true, batch: TEC_BATCH, exclude: failed },
          headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
        });

        const imported = response?.imported || 0;
        const errors = response?.errors || 0;
        const remaining = response?.remaining || 0;

        total.imported += imported;
        total.errors += errors;
        total.results.push(...(response?.results || []));
        total.non_default_ids.push(...(response?.non_default_ids || []));
        total.non_default_count = total.non_default_ids.length;
        total.recurring_flattened += response?.recurring_flattened || 0;
        (response?.results || []).forEach((row) => {
          if (!row?.success && row?.tec_id) failed.push(row.tec_id);
        });

        if (first) {
          // Already-imported events are counted once, on the first request.
          total.skipped = response?.skipped || 0;
          total.notice = response?.notice || "";
          first = false;
        }

        const done = total.imported + total.errors;
        setTecState((s) => ({ ...s, progress: { done, total: done + remaining } }));

        // Stop when nothing is left, or when a request made no headway.
        if (remaining <= 0 || imported + errors === 0) break;
      }

      setTecState((s) => ({ ...s, importing: false, result: total, progress: null }));
      if (total.imported > 0) {
        showToast({
          message: sprintf(
            /* translators: %d: number of imported events */
            _n(
              "%d event imported.",
              "%d events imported.",
              total.imported,
              "eventkoi-lite"
            ),
            total.imported
          ),
        });
      }
      if (!total.imported && total.skipped > 0 && total.notice) {
        showToast({ message: total.notice });
      }
      if (total.errors > 0) {
        showToastError(
          sprintf(
            /* translators: %d: number of failed events */
            _n(
              "%d event failed.",
              "%d events failed.",
              total.errors,
              "eventkoi-lite"
            ),
            total.errors
          )
        );
      }
    } catch (err) {
      showToastError(err?.message ?? __("Import failed.", "eventkoi-lite"));
      // What was imported before the failure stays; running the import again
      // carries on with the rest.
      setTecState((s) => ({
        ...s,
        importing: false,
        progress: null,
        result: total.imported > 0 ? total : null,
      }));
    }
  };

  // Reassign this import's non-default-calendar events to the default calendar
  // so they show on Lite's default-calendar front end.
  const moveTecToDefault = async () => {
    const ids = tecState.result?.non_default_ids || [];
    if (!ids.length) return;
    const response = await apiRequest({
      path: `${eventkoi_params.api}/tec-import/move-to-default`,
      method: "POST",
      data: { event_ids: ids },
      headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
    });
    setTecState((s) => ({
      ...s,
      result: { ...s.result, non_default_count: 0, non_default_ids: [] },
    }));
    showToast({
      message: sprintf(
        _n(
          "%d event moved to the default calendar.",
          "%d events moved to the default calendar.",
          response?.moved || 0,
          "eventkoi-lite",
        ),
        response?.moved || 0,
      ),
    });
  };

  // ICS handlers.
  const handleICSUpload = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;

    const content = await file.text();
    setIcsState((s) => ({ ...s, importing: true, parsed: null, result: null }));

    try {
      // Parse the file.
      const parsed = await apiRequest({
        path: `${eventkoi_params.api}/ics-import/parse`,
        method: "POST",
        data: { content },
        headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
      });

      if (!parsed?.cache_key || parsed.events_count === 0) {
        const msg = parsed?.skipped > 0
          ? __("All events already imported.", "eventkoi-lite")
          : __("No events found in file.", "eventkoi-lite");
        showToastError(msg);
        setIcsState((s) => ({ ...s, importing: false, parsed }));
        e.target.value = "";
        return;
      }

      // Import immediately.
      const response = await apiRequest({
        path: `${eventkoi_params.api}/ics-import/run`,
        method: "POST",
        data: { cache_key: parsed.cache_key },
        headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
      });

      setIcsState((s) => ({ ...s, importing: false, result: response, parsed: null }));
      if (response?.imported > 0) {
        showToast({
          message: sprintf(
            /* translators: %d: number of imported events */
            _n(
              "%d event imported.",
              "%d events imported.",
              response.imported,
              "eventkoi-lite"
            ),
            response.imported
          ),
        });
      }
      if (response?.errors > 0) {
        showToastError(
          sprintf(
            /* translators: %d: number of failed events */
            _n(
              "%d event failed.",
              "%d events failed.",
              response.errors,
              "eventkoi-lite"
            ),
            response.errors
          )
        );
      }
    } catch {
      showToastError(__("Import failed.", "eventkoi-lite"));
      setIcsState((s) => ({ ...s, importing: false }));
    }

    e.target.value = "";
  };

  const { data: tec, loading: tecLoading, importing: tecImporting, result: tecResult } = tecState;
  const tecInstalled = tec?.installed;
  const tecAvailable = tecInstalled && tec?.events_count > 0;
  const tecDone = tecResult?.imported > 0;

  return (
    <div className="grid min-w-0 grid-cols-1 gap-8">
      <Box>
        <div className="grid w-full grid-cols-1">
          <Panel variant="header" className="gap-1">
            <Heading level={3}>{__("Import events", "eventkoi-lite")}</Heading>
            <p className="text-sm text-muted-foreground">
              {__("Import events from other calendar plugins, or from ICS and CSV files.", "eventkoi-lite")}
            </p>
          </Panel>
          <Panel className="gap-8 pt-2">
      <div className="grid gap-4 sm:grid-cols-2">
        <IntegrationCard
          name="The Events Calendar"
          description={__(
            "Import events, venues, organizers, and categories from TEC.",
            "eventkoi-lite",
          )}
          icon={<img src={TEC_ICON_URL} alt="The Events Calendar" className="h-10 w-10 rounded-lg flex-shrink-0" />}
          loading={tecLoading}
          installed={tecInstalled}
          available={tecAvailable}
          importing={tecImporting}
          progress={tecState.progress}
          done={tecDone}
          count={tec?.events_count || 0}
          totalCount={tec?.total_events || 0}
          result={tecResult}
          data={tec}
          onImport={importTEC}
          onMoveToDefault={moveTecToDefault}
          onViewEvents={() => navigate("/events")}
        />

        <ICSImportCard
          importing={icsState.importing}
          result={icsState.result}
          onUpload={() => icsFileRef.current?.click()}
          onViewEvents={() => navigate("/events")}
        />

        <CSVImportCard onOpen={() => setCsvImportOpen(true)} />

        <URLImportCard
          onOpen={() => setUrlImportOpen(true)}
        />

        <URLImportDialog
          open={urlImportOpen}
          onOpenChange={setUrlImportOpen}
          onImported={() => navigate("/events")}
        />

        <CSVImportDialog
          open={csvImportOpen}
          onOpenChange={setCsvImportOpen}
          onViewEvents={() => navigate("/events")}
        />
      </div>
          </Panel>
        </div>
      </Box>

      <input
        ref={icsFileRef}
        type="file"
        accept=".ics,.ical,.ifb,.icalendar"
        className="hidden"
        onChange={handleICSUpload}
      />
    </div>
  );
}

function IntegrationCard({
  data,
  name,
  description,
  icon,
  loading,
  installed,
  available,
  importing,
  progress,
  done,
  count,
  totalCount,
  result,
  onImport,
  onMoveToDefault,
  onViewEvents,
}) {
  const inactive = !loading && !installed;
  const [movingToDefault, setMovingToDefault] = useState(false);

  const handleMoveToDefault = async () => {
    if (!onMoveToDefault) return;
    setMovingToDefault(true);
    try {
      await onMoveToDefault();
    } catch (err) {
      showToastError(err?.message ?? __("Could not move events.", "eventkoi-lite"));
    } finally {
      setMovingToDefault(false);
    }
  };

  return (
    <div className="group flex flex-col rounded-xl border bg-card shadow-sm transition-all duration-200 hover:shadow-md">
      <div className="flex items-start gap-4 p-5 flex-1">
        <div className="flex-shrink-0">
          {icon}
        </div>
        <div className="flex-1 min-w-0">
          <p className="text-sm font-semibold [overflow-wrap:anywhere]">{name}</p>
          <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
            {description}
          </p>
        </div>
      </div>

      <div className="px-5 py-3 mt-auto border-t bg-muted/20 flex items-center justify-between gap-3" style={{ minHeight: 61 }}>
        {loading && (
          <span className="inline-flex items-center gap-2 text-xs text-muted-foreground">
            <Loader2 aria-hidden="true" className="h-3.5 w-3.5 animate-spin" />
            {__("Detecting...", "eventkoi-lite")}
          </span>
        )}

        {inactive && (
          <p className="text-xs text-muted-foreground">
            {__("Activate the plugin to import", "eventkoi-lite")}
          </p>
        )}

        {!loading && installed && !available && !done && (
          <p className="text-xs text-muted-foreground">
            {totalCount > 0
              ? __("All events already imported", "eventkoi-lite")
              : __("No events found.", "eventkoi-lite")}
          </p>
        )}

        {!loading && available && !done && !importing && (
          <>
            <span className="text-xs text-muted-foreground">
              {sprintf(
                _n("%d event available", "%d events available", count, "eventkoi-lite"),
                count,
              )}
            </span>
            <Dialog>
              <DialogTrigger asChild>
                <Button size="sm" variant="outline" className="h-8 text-xs px-3.5">
                  {__("Import", "eventkoi-lite")}
                </Button>
              </DialogTrigger>
              <DialogContent className="sm:max-w-md">
                <DialogHeader>
                  <div className="flex items-center gap-3 mb-1">
                    <img src={TEC_ICON_URL} alt="The Events Calendar" className="h-8 w-8 rounded-lg" />
                    <DialogTitle className="text-base">
                      {__("Import from The Events Calendar", "eventkoi-lite")}
                    </DialogTitle>
                  </div>
                  <DialogDescription className="text-sm leading-relaxed">
                    {__("This will import the following into EventKoi:", "eventkoi-lite")}
                  </DialogDescription>
                  <ul className="text-sm text-muted-foreground mt-2 space-y-1.5 pl-1">
                    <li className="flex items-center gap-2">
                      <span className="h-1 w-1 rounded-full bg-muted-foreground/50 flex-shrink-0" />
                      {`${count} event${count !== 1 ? "s" : ""}`}
                    </li>
                    <li className="flex items-center gap-2">
                      <span className="h-1 w-1 rounded-full bg-muted-foreground/50 flex-shrink-0" />
                      {__("Venues, categories & featured images", "eventkoi-lite")}
                    </li>
                  </ul>
                  <p className="text-xs text-muted-foreground/70 mt-3">
                    {__("Previously imported events are skipped, not updated. Delete an event\u2019s EventKoi copy to re-import it.", "eventkoi-lite")}
                  </p>
                  {data?.currency_mismatch && (
                    <div className="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                      <p className="font-medium">
                        {sprintf(
                          /* translators: 1: TEC currency code, 2: EventKoi currency code. */
                          __("Currency mismatch: Event Tickets charges %1$s, but your checkout currency is %2$s.", "eventkoi-lite"),
                          data.currency_mismatch.tec,
                          data.currency_mismatch.eventkoi
                        )}
                      </p>
                      <p className="mt-1.5">
                        {__("To keep ticket prices, change your currency first in", "eventkoi-lite")}{" "}
                        <Link to="/settings/payments" className="underline font-medium">
                          {__("Settings \u2192 Payments", "eventkoi-lite")}
                        </Link>
                        {". "}
                        {__("If you import as is, paid ticket types are added without pricing.", "eventkoi-lite")}
                      </p>
                    </div>
                  )}
                </DialogHeader>
                <DialogFooter className="mt-2">
                  <DialogClose asChild>
                    <Button variant="outline" className="cursor-pointer shadow-none border-solid">
                      {__("Cancel", "eventkoi-lite")}
                    </Button>
                  </DialogClose>
                  <Button onClick={onImport} className="gap-1.5 cursor-pointer shadow-none" style={{ border: "1px solid transparent" }}>
                    <Download aria-hidden="true" className="h-3.5 w-3.5" />
                    {__("Import", "eventkoi-lite")}
                  </Button>
                </DialogFooter>
              </DialogContent>
            </Dialog>
          </>
        )}

        {!loading && importing && (
          <span className="inline-flex items-center gap-2 text-xs text-muted-foreground">
            <Loader2 aria-hidden="true" className="h-3.5 w-3.5 animate-spin" />
            {progress?.total > 0
              ? sprintf(
                  /* translators: 1: events handled so far, 2: events to import in total. */
                  __("Importing events... %1$d of %2$d", "eventkoi-lite"),
                  progress.done,
                  progress.total
                )
              : __("Importing events...", "eventkoi-lite")}
          </span>
        )}

        {!loading && done && (
          <>
            <span className="inline-flex items-center gap-1.5 text-xs text-green-600 font-medium">
              {sprintf(
                _n("%d event imported", "%d events imported", result?.imported || 0, "eventkoi-lite"),
                result?.imported || 0,
              )}
            </span>
            <Button
              variant="ghost"
              size="sm"
              onClick={onViewEvents}
              className="h-8 gap-1.5 text-xs"
            >
              {__("View events", "eventkoi-lite")}
              <ArrowRight aria-hidden="true" className="h-3 w-3" />
            </Button>
          </>
        )}
      </div>

      {!loading && done && result?.non_default_count > 0 && (
        <div className="px-5 py-4 border-t bg-amber-50 dark:bg-amber-950/30">
          <p className="text-xs leading-relaxed text-amber-900 dark:text-amber-200">
            {__(
              "This import includes events across multiple calendars, but EventKoi Lite only displays the default calendar. You can move everything into the default calendar now, or upgrade to Pro to keep them separated.",
              "eventkoi-lite",
            )}
          </p>
          <Button
            size="sm"
            variant="outline"
            className="mt-3 h-8 text-xs"
            onClick={handleMoveToDefault}
            disabled={movingToDefault}
          >
            {movingToDefault && <Loader2 aria-hidden="true" className="mr-1.5 h-3.5 w-3.5 animate-spin" />}
            {__("Move all events into default calendar", "eventkoi-lite")}
          </Button>
        </div>
      )}

      {!loading && done && result?.recurring_flattened > 0 && (
        <div className="px-5 py-4 border-t bg-amber-50 dark:bg-amber-950/30">
          <p className="text-xs leading-relaxed text-amber-900 dark:text-amber-200">
            {sprintf(
              /* translators: %d: number of recurring events flattened. */
              _n(
                "This import includes %d recurring event. EventKoi Lite doesn't support recurring events, so only its first occurrence was imported as a standard event.",
                "This import includes %d recurring events. EventKoi Lite doesn't support recurring events, so only the first occurrence of each was imported as a standard event.",
                result.recurring_flattened,
                "eventkoi-lite",
              ),
              result.recurring_flattened,
            )}
          </p>
          <a
            href={upgradeUrl("import-recurring", "import")}
            target="_blank"
            rel="noopener noreferrer"
            className="mt-3 inline-flex h-8 items-center rounded-md border border-amber-300 bg-white px-3 text-xs font-medium text-amber-900 no-underline hover:bg-amber-100 dark:border-amber-800 dark:bg-transparent dark:text-amber-100"
          >
            {__("Upgrade to Pro to import recurring events", "eventkoi-lite")}
          <NewTabNote /></a>
        </div>
      )}
    </div>
  );
}

function ICSImportCard({
  importing,
  result,
  onUpload,
  onViewEvents,
}) {
  const done = result?.imported > 0;

  return (
    <div className="group flex flex-col rounded-xl border bg-card shadow-sm transition-all duration-200 hover:shadow-md">
      <div className="flex items-start gap-4 p-5 flex-1">
        <div className="flex-shrink-0">
          <div className="h-10 w-10 rounded-lg bg-primary/10 flex items-center justify-center">
            <CalendarDays aria-hidden="true" className="h-5 w-5 text-primary" />
          </div>
        </div>
        <div className="flex-1 min-w-0">
          <p className="text-sm font-semibold [overflow-wrap:anywhere]">
            {__("ICS / iCal File", "eventkoi-lite")}
          </p>
          <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
            {__("Import from Google Calendar, Apple Calendar, Outlook, or any .ics file.", "eventkoi-lite")}
          </p>
        </div>
      </div>

      <div className="px-5 py-3 mt-auto border-t bg-muted/20 flex flex-wrap items-center justify-between gap-x-3 gap-y-1" style={{ minHeight: 61 }}>
        {!importing && !done && (
          <>
            <p className="text-xs text-muted-foreground">
              {__("Select a .ics file to import", "eventkoi-lite")}
            </p>
            <Button size="sm" variant="outline" className="h-8 text-xs px-3.5 flex-shrink-0" onClick={onUpload}>
              {__("Upload", "eventkoi-lite")}
            </Button>
          </>
        )}

        {importing && (
          <span className="inline-flex items-center gap-2 text-xs text-muted-foreground">
            <Loader2 aria-hidden="true" className="h-3.5 w-3.5 animate-spin" />
            {__("Importing events...", "eventkoi-lite")}
          </span>
        )}

        {!importing && done && (
          <>
            <span className="inline-flex items-center gap-1.5 text-xs text-green-600 font-medium">
              {sprintf(
                _n("%d event imported", "%d events imported", result?.imported || 0, "eventkoi-lite"),
                result?.imported || 0,
              )}
            </span>
            <div className="flex items-center gap-1">
              <Button
                variant="ghost"
                size="sm"
                onClick={onViewEvents}
                className="h-8 gap-1.5 text-xs"
              >
                {__("View events", "eventkoi-lite")}
                <ArrowRight aria-hidden="true" className="h-3 w-3" />
              </Button>
              <Button size="sm" variant="outline" className="h-8 text-xs px-3.5 flex-shrink-0" onClick={onUpload}>
                {__("Upload", "eventkoi-lite")}
              </Button>
            </div>
          </>
        )}
      </div>
    </div>
  );
}

function CSVImportCard({ onOpen }) {
  return (
    <div className="group flex flex-col rounded-xl border bg-card shadow-sm transition-all duration-200 hover:shadow-md">
      <div className="flex items-start gap-4 p-5 flex-1">
        <div className="flex-shrink-0">
          <div className="h-10 w-10 rounded-lg bg-primary/10 flex items-center justify-center">
            <FileSpreadsheet aria-hidden="true" className="h-5 w-5 text-primary" />
          </div>
        </div>
        <div className="flex-1 min-w-0">
          <p className="text-sm font-semibold [overflow-wrap:anywhere]">
            {__("CSV File", "eventkoi-lite")}
          </p>
          <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
            {__("Import from Excel, Google Sheets, or any spreadsheet saved as CSV.", "eventkoi-lite")}
          </p>
        </div>
      </div>

      <div className="px-5 py-3 mt-auto border-t bg-muted/20 flex items-center justify-between gap-3" style={{ minHeight: 61 }}>
        <p className="text-xs text-muted-foreground">
          {__("Match columns and preview first", "eventkoi-lite")}
        </p>
        <Button size="sm" variant="outline" className="h-8 text-xs px-3.5 flex-shrink-0" onClick={onOpen}>
          {__("Import", "eventkoi-lite")}
        </Button>
      </div>
    </div>
  );
}

function URLImportCard({ onOpen }) {
  return (
    <div className="group flex flex-col rounded-xl border bg-card shadow-sm transition-all duration-200 hover:shadow-md">
      <div className="flex items-start gap-4 p-5 flex-1">
        <div className="flex-shrink-0">
          <div className="h-10 w-10 rounded-lg bg-primary/10 flex items-center justify-center">
            <Link2 aria-hidden="true" className="h-5 w-5 text-primary" />
          </div>
        </div>
        <div className="flex-1 min-w-0">
          <p className="text-sm font-semibold [overflow-wrap:anywhere]">
            {__("Import from URL", "eventkoi-lite")}
          </p>
          <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
            {__("Paste a link to any event page to import it.", "eventkoi-lite")}
          </p>
        </div>
      </div>

      <div className="px-5 py-3 mt-auto border-t bg-muted/20 flex items-center justify-between gap-3" style={{ minHeight: 61 }}>
        <p className="text-xs text-muted-foreground">
          {__("Supports structured data & OG tags", "eventkoi-lite")}
        </p>
        <Button size="sm" variant="outline" className="h-8 text-xs px-3.5 flex-shrink-0" onClick={onOpen}>
          {__("Import", "eventkoi-lite")}
        </Button>
      </div>
    </div>
  );
}
