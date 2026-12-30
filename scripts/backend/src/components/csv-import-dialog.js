import { useEffect, useMemo, useRef, useState } from "react";
import { __, _n, sprintf } from "@wordpress/i18n";
import apiRequest from "@wordpress/api-fetch";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Progress } from "@/components/ui/progress";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  decodeCsv,
  detectDateOrder,
  guessMapping,
  mapRow,
  parseCsv,
  toCsv,
} from "@/lib/csv";
import { cn } from "@/lib/utils";
import { AlertCircle, FileSpreadsheet, Loader2, Upload } from "lucide-react";

const MAX_BYTES = 5 * 1024 * 1024;
const MAX_ROWS = 5000;
const CHECK_BATCH = 200;
const IMPORT_BATCH = 20;
const LIST_LIMIT = 100;
const NONE = "none";

const FIELDS = [
  { key: "title", label: __("Title", "eventkoi-lite"), required: true },
  { key: "description", label: __("Description", "eventkoi-lite") },
  { key: "start_date", label: __("Start date", "eventkoi-lite"), required: true },
  { key: "start_time", label: __("Start time", "eventkoi-lite") },
  { key: "end_date", label: __("End date", "eventkoi-lite") },
  { key: "end_time", label: __("End time", "eventkoi-lite") },
  { key: "all_day", label: __("All day", "eventkoi-lite") },
  { key: "location", label: __("Location name", "eventkoi-lite") },
  { key: "address", label: __("Address", "eventkoi-lite") },
  { key: "image", label: __("Image link", "eventkoi-lite") },
];

const FILE_ERRORS = {
  empty: __("This file is empty.", "eventkoi-lite"),
  binary: __(
    "This is not a CSV file. In your spreadsheet, choose Save as or Download, then CSV.",
    "eventkoi-lite"
  ),
  unclosed: __(
    "This file has a quotation mark that is never closed, so its rows cannot be told apart. Save it as CSV again and retry.",
    "eventkoi-lite"
  ),
  "no-headers": __(
    "The first row must hold the column names, such as Title and Start date. Add it above your events and try again.",
    "eventkoi-lite"
  ),
  "no-rows": __(
    "This file has column names but no events below them.",
    "eventkoi-lite"
  ),
};

const post = (action, data) =>
  apiRequest({
    path: `${eventkoi_params.api}/csv-import/${action}`,
    method: "POST",
    data,
    headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
  });

// The order used when the dates in the file do not settle it.
function siteDateOrder() {
  const format = String(eventkoi_params.date_format || "");
  const day = format.search(/[dj]/);
  const month = format.search(/[nmFM]/);
  if (day !== -1 && month !== -1 && /[nm]/.test(format)) {
    return month < day ? "mdy" : "dmy";
  }
  return eventkoi_params.locale === "en_US" ? "mdy" : "dmy";
}

function siteTimezoneName() {
  const zone = String(eventkoi_params.timezone || "UTC");
  return /^[+-]/.test(zone) ? `UTC${zone}` : zone.replace(/_/g, " ");
}

function downloadSample() {
  const year = new Date().getFullYear() + 1;
  const rows = [
    FIELDS.map(({ label }) => label),
    [
      __("Summer concert", "eventkoi-lite"),
      __("Live music in the park.", "eventkoi-lite"),
      `${year}-06-12`,
      "18:00",
      `${year}-06-12`,
      "21:30",
      "",
      __("City Park", "eventkoi-lite"),
      __("1 Park Road", "eventkoi-lite"),
      "",
    ],
    [
      __("Book fair", "eventkoi-lite"),
      __("Open all weekend.", "eventkoi-lite"),
      `${year}-09-04`,
      "",
      `${year}-09-05`,
      "",
      __("Yes", "eventkoi-lite"),
      __("Town Hall", "eventkoi-lite"),
      "",
      "",
    ],
  ].map((row) => row.slice(0, FIELDS.length));

  const url = URL.createObjectURL(
    new Blob([toCsv(rows)], { type: "text/csv;charset=utf-8" })
  );
  const link = document.createElement("a");
  link.href = url;
  link.download = "eventkoi-sample.csv";
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function CSVImportDialog({
  open,
  onOpenChange,
  onImported,
  onViewEvents,
}) {
  const [step, setStep] = useState("file");
  const [error, setError] = useState("");
  const [file, setFile] = useState(null);
  const [mapping, setMapping] = useState({});
  const [pickedOrder, setPickedOrder] = useState("");
  const [checked, setChecked] = useState([]);
  const [progress, setProgress] = useState(null);
  const [outcome, setOutcome] = useState(null);

  const inputRef = useRef(null);
  const bodyRef = useRef(null);
  // Changes when the dialog closes, so work still under way is dropped.
  const session = useRef(0);

  const importing = step === "import" && !error;

  // The button that was used is gone in the next step, so move on to its text.
  useEffect(() => {
    if (open && step !== "file") {
      bodyRef.current?.focus();
    }
  }, [open, step]);

  const reset = () => {
    session.current += 1;
    setStep("file");
    setError("");
    setFile(null);
    setMapping({});
    setPickedOrder("");
    setChecked([]);
    setProgress(null);
    setOutcome(null);
  };

  const handleOpenChange = (nextOpen) => {
    if (importing) return;
    if (!nextOpen) reset();
    onOpenChange(nextOpen);
  };

  const readFile = async (picked) => {
    if (!picked) return;
    setError("");

    if (picked.size > MAX_BYTES) {
      setError(
        __("This file is over 5 MB. Split it into smaller files.", "eventkoi-lite")
      );
      return;
    }

    let parsed;
    try {
      parsed = parseCsv(
        decodeCsv(await picked.arrayBuffer(), eventkoi_params.locale)
      );
    } catch {
      setError(__("This file could not be read.", "eventkoi-lite"));
      return;
    }

    if (parsed.error) {
      setError(FILE_ERRORS[parsed.error]);
      return;
    }

    if (parsed.rows.length > MAX_ROWS) {
      setError(
        sprintf(
          /* translators: %s: number of events. */
          __("This file has more than %s events. Split it into smaller files.", "eventkoi-lite"),
          MAX_ROWS.toLocaleString()
        )
      );
      return;
    }

    setFile({ name: picked.name, ...parsed });
    setMapping(guessMapping(parsed.headers, FIELDS));
    setPickedOrder("");
    setStep("match");
  };

  const dates = useMemo(() => {
    if (!file) return { numeric: false, order: "" };
    const columns = [mapping.start_date, mapping.end_date].filter(
      (index) => index !== undefined
    );
    return detectDateOrder(
      file.rows.flatMap(({ cells }) => columns.map((index) => cells[index] || ""))
    );
  }, [file, mapping.start_date, mapping.end_date]);

  const dateOrder = pickedOrder || dates.order || siteDateOrder();

  const missing = FIELDS.filter(
    ({ key, required }) => required && mapping[key] === undefined
  );

  const setColumn = (key, value) => {
    setMapping((current) => {
      const next = { ...current };
      if (value === NONE) {
        delete next[key];
      } else {
        next[key] = Number(value);
      }
      return next;
    });
  };

  const check = async () => {
    const run = ++session.current;
    const rows = file.rows.map((row) => mapRow(row, mapping));
    const seen = new Set();
    const found = [];

    setError("");
    setProgress({ done: 0, total: rows.length });

    try {
      for (let i = 0; i < rows.length; i += CHECK_BATCH) {
        const batch = rows.slice(i, i + CHECK_BATCH);
        const response = await post("check", {
          rows: batch,
          date_order: dateOrder,
        });
        if (run !== session.current) return;

        response.results.forEach((result, index) => {
          let { status } = result;
          if (status === "new" && seen.has(result.uid)) {
            status = "duplicate";
          }
          if (result.uid) seen.add(result.uid);
          found.push({ ...result, status, data: batch[index] });
        });
        setProgress({ done: i + batch.length, total: rows.length });
      }

      setChecked(found);
      setStep("preview");
    } catch (err) {
      if (run !== session.current) return;
      setError(err?.message || __("The file could not be checked.", "eventkoi-lite"));
    }
    setProgress(null);
  };

  const ready = checked.filter(({ status }) => status === "new");

  const runImport = async (from = null) => {
    const total = from || {
      done: 0,
      imported: 0,
      exists: 0,
      images: 0,
      failed: [],
    };

    setStep("import");
    setError("");
    setOutcome({ ...total });

    try {
      while (total.done < ready.length) {
        const batch = ready.slice(total.done, total.done + IMPORT_BATCH);
        const response = await post("run", {
          rows: batch.map(({ data }) => data),
          date_order: dateOrder,
        });

        response.results.forEach((result) => {
          if (result.status === "imported") total.imported += 1;
          if (result.status === "exists") total.exists += 1;
          if (result.status === "error") total.failed.push(result);
          if (result.image_failed) total.images += 1;
        });
        total.done += batch.length;
        setOutcome({ ...total });
      }
      setStep("done");
    } catch (err) {
      setError(err?.message || __("Import failed.", "eventkoi-lite"));
    }

    if (total.imported > 0) onImported?.();
  };

  const counts = {
    new: ready.length,
    exists: checked.filter(({ status }) => status === "exists").length,
    duplicate: checked.filter(({ status }) => status === "duplicate").length,
    error: checked.filter(({ status }) => status === "error").length,
  };

  // Rows that need a look come first.
  const listed = useMemo(() => {
    const rank = (row) =>
      row.status === "error"
        ? 0
        : row.status === "new" && row.warnings?.length
          ? 1
          : 2;
    return [...checked].sort((a, b) => rank(a) - rank(b)).slice(0, LIST_LIMIT);
  }, [checked]);

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent
        className="flex flex-col overflow-hidden sm:max-w-2xl"
        onInteractOutside={(event) => {
          // A stray click should not throw away a matched file.
          if (step !== "file") event.preventDefault();
        }}
      >
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <FileSpreadsheet className="h-5 w-5" aria-hidden="true" />
            {__("Import from CSV file", "eventkoi-lite")}
          </DialogTitle>
          <DialogDescription className="[overflow-wrap:anywhere]">
            {step === "file" &&
              __(
                "Add many events at once from Excel, Google Sheets, or any spreadsheet saved as CSV.",
                "eventkoi-lite"
              )}
            {step === "match" &&
              sprintf(
                /* translators: 1: file name, 2: number of events. */
                _n(
                  "%1$s has %2$d event. Choose which column goes where.",
                  "%1$s has %2$d events. Choose which column goes where.",
                  file.rows.length,
                  "eventkoi-lite"
                ),
                file.name,
                file.rows.length
              )}
            {step === "preview" &&
              sprintf(
                /* translators: %s: time zone. */
                __(
                  "Nothing has been added yet. Times are in your site's time zone, %s.",
                  "eventkoi-lite"
                ),
                siteTimezoneName()
              )}
            {step === "import" &&
              __("Keep this window open until the import is done.", "eventkoi-lite")}
            {step === "done" && __("The import is done.", "eventkoi-lite")}
          </DialogDescription>
        </DialogHeader>

        <div
          ref={bodyRef}
          tabIndex={-1}
          className="-mx-1 flex min-h-[260px] min-w-0 flex-col gap-4 overflow-y-auto px-1 py-2 outline-none"
        >
          {step === "file" && (
            <>
              <button
                type="button"
                className="flex flex-1 cursor-pointer flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border bg-muted/40 px-6 py-10 text-center text-foreground shadow-none hover:bg-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                onClick={() => inputRef.current?.click()}
                onDragOver={(event) => event.preventDefault()}
                onDrop={(event) => {
                  event.preventDefault();
                  readFile(event.dataTransfer.files?.[0]);
                }}
              >
                <Upload className="h-5 w-5 text-muted-foreground" aria-hidden="true" />
                <span className="text-sm font-medium">
                  {__("Choose a CSV file or drop it here", "eventkoi-lite")}
                </span>
                <span className="text-xs text-muted-foreground">
                  {__("The first row holds the column names.", "eventkoi-lite")}
                </span>
              </button>
              <input
                ref={inputRef}
                type="file"
                accept=".csv,.tsv,.txt,text/csv"
                aria-label={__("CSV file", "eventkoi-lite")}
                className="hidden"
                onChange={(event) => {
                  readFile(event.target.files?.[0]);
                  event.target.value = "";
                }}
              />
            </>
          )}

          {step === "match" && (
            <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
              {FIELDS.map(({ key, label, required }) => (
                <ColumnSelect
                  key={key}
                  id={`csv-import-${key}`}
                  label={label}
                  required={required}
                  file={file}
                  value={mapping[key]}
                  disabled={!!progress}
                  onChange={(value) => setColumn(key, value)}
                />
              ))}

              {dates.numeric && (
                <Field
                  id="csv-import-order"
                  label={__("Date format in the file", "eventkoi-lite")}
                  hint={
                    dates.order || pickedOrder
                      ? ""
                      : __(
                          "These dates can be read both ways, so check them in the preview.",
                          "eventkoi-lite"
                        )
                  }
                >
                  <Select
                    value={dateOrder}
                    onValueChange={setPickedOrder}
                    disabled={!!progress}
                  >
                    <SelectTrigger id="csv-import-order">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="dmy">
                        {__("Day first (31/12/2027)", "eventkoi-lite")}
                      </SelectItem>
                      <SelectItem value="mdy">
                        {__("Month first (12/31/2027)", "eventkoi-lite")}
                      </SelectItem>
                    </SelectContent>
                  </Select>
                </Field>
              )}
            </div>
          )}

          {step === "preview" && (
            <>
              <p className="text-sm font-medium" role="status">
                {[
                  sprintf(
                    /* translators: %d: number of events. */
                    _n(
                      "%d event ready to import",
                      "%d events ready to import",
                      counts.new,
                      "eventkoi-lite"
                    ),
                    counts.new
                  ),
                  counts.exists > 0 &&
                    sprintf(
                      /* translators: %d: number of events. */
                      __("%d already imported", "eventkoi-lite"),
                      counts.exists
                    ),
                  counts.duplicate > 0 &&
                    sprintf(
                      /* translators: %d: number of rows. */
                      _n(
                        "%d repeated row",
                        "%d repeated rows",
                        counts.duplicate,
                        "eventkoi-lite"
                      ),
                      counts.duplicate
                    ),
                  counts.error > 0 &&
                    sprintf(
                      /* translators: %d: number of rows. */
                      _n(
                        "%d row with a problem",
                        "%d rows with a problem",
                        counts.error,
                        "eventkoi-lite"
                      ),
                      counts.error
                    ),
                ]
                  .filter(Boolean)
                  .join(", ")}
              </p>
              <RowList rows={listed} />
              {checked.length > listed.length && (
                <p className="text-xs text-muted-foreground">
                  {sprintf(
                    /* translators: 1: rows shown, 2: rows in total. */
                    __("Showing %1$d of %2$d rows. Rows with a problem come first.", "eventkoi-lite"),
                    listed.length,
                    checked.length
                  )}
                </p>
              )}
              {counts.error > 0 && (
                <p className="text-xs text-muted-foreground">
                  {__(
                    "Rows with a problem are left out. You can fix them in your spreadsheet and import the file again. Events already imported are skipped.",
                    "eventkoi-lite"
                  )}
                </p>
              )}
            </>
          )}

          {step === "import" && (
            <div className="flex flex-1 flex-col justify-center gap-3">
              <p className="text-sm" role="status">
                {sprintf(
                  /* translators: 1: events handled so far, 2: events to import in total. */
                  __("Importing events... %1$d of %2$d", "eventkoi-lite"),
                  outcome.done,
                  ready.length
                )}
              </p>
              <Progress
                className="h-2"
                aria-label={__("Import progress", "eventkoi-lite")}
                value={(outcome.done / ready.length) * 100}
              />
            </div>
          )}

          {step === "done" && (
            <>
              <div
                className={cn(
                  "flex flex-col gap-1",
                  outcome.failed.length === 0 &&
                    "flex-1 items-center justify-center text-center"
                )}
                role="status"
              >
                <p className="text-base font-medium">
                  {sprintf(
                    /* translators: %d: number of imported events */
                    _n(
                      "%d event imported.",
                      "%d events imported.",
                      outcome.imported,
                      "eventkoi-lite"
                    ),
                    outcome.imported
                  )}
                </p>
                {outcome.exists > 0 && (
                  <p className="text-sm text-muted-foreground">
                    {sprintf(
                      /* translators: %d: number of events. */
                      _n(
                        "%d event was already imported and was skipped.",
                        "%d events were already imported and were skipped.",
                        outcome.exists,
                        "eventkoi-lite"
                      ),
                      outcome.exists
                    )}
                  </p>
                )}
                {outcome.images > 0 && (
                  <p className="text-sm text-muted-foreground">
                    {sprintf(
                      /* translators: %d: number of images. */
                      _n(
                        "%d image could not be downloaded. Its event was added without it.",
                        "%d images could not be downloaded. Their events were added without them.",
                        outcome.images,
                        "eventkoi-lite"
                      ),
                      outcome.images
                    )}
                  </p>
                )}
                {outcome.failed.length > 0 && (
                  <p className="text-sm text-muted-foreground">
                    {sprintf(
                      /* translators: %d: number of failed events */
                      _n(
                        "%d event failed.",
                        "%d events failed.",
                        outcome.failed.length,
                        "eventkoi-lite"
                      ),
                      outcome.failed.length
                    )}
                  </p>
                )}
              </div>
              {outcome.failed.length > 0 && (
                <RowList rows={outcome.failed.slice(0, LIST_LIMIT)} />
              )}
            </>
          )}

          {error && (
            <div
              className="flex items-start gap-2 text-sm text-destructive"
              role="alert"
            >
              <AlertCircle
                className="h-4 w-4 mt-0.5 flex-shrink-0"
                aria-hidden="true"
              />
              <span>{error}</span>
            </div>
          )}
        </div>

        <div className="flex flex-wrap items-center justify-end gap-2">
          {step === "file" && (
            <>
              <Button
                variant="link"
                className="me-auto h-auto p-0 font-normal text-muted-foreground underline"
                onClick={downloadSample}
              >
                {__("Download a sample file", "eventkoi-lite")}
              </Button>
              <Button variant="outline" onClick={() => handleOpenChange(false)}>
                {__("Cancel", "eventkoi-lite")}
              </Button>
            </>
          )}

          {step === "match" && (
            <>
              {missing.length > 0 && (
                <p className="me-auto text-xs text-muted-foreground">
                  {sprintf(
                    /* translators: %s: field names. */
                    __("Still to choose: %s", "eventkoi-lite"),
                    missing.map(({ label }) => label).join(", ")
                  )}
                </p>
              )}
              <Button variant="outline" onClick={reset}>
                {__("Back", "eventkoi-lite")}
              </Button>
              <Button
                onClick={check}
                disabled={missing.length > 0 || !!progress}
              >
                {progress && (
                  <Loader2
                    className="h-4 w-4 mr-2 animate-spin"
                    aria-hidden="true"
                  />
                )}
                {progress
                  ? __("Checking...", "eventkoi-lite")
                  : __("Preview", "eventkoi-lite")}
              </Button>
            </>
          )}

          {step === "preview" && (
            <>
              <Button variant="outline" onClick={() => setStep("match")}>
                {__("Back", "eventkoi-lite")}
              </Button>
              <Button onClick={() => runImport()} disabled={counts.new === 0}>
                {counts.new === 0
                  ? __("Nothing to import", "eventkoi-lite")
                  : sprintf(
                      /* translators: %d: number of events. */
                      _n(
                        "Import %d event",
                        "Import %d events",
                        counts.new,
                        "eventkoi-lite"
                      ),
                      counts.new
                    )}
              </Button>
            </>
          )}

          {step === "import" && (
            <>
              {error && (
                <Button variant="outline" onClick={() => handleOpenChange(false)}>
                  {__("Close", "eventkoi-lite")}
                </Button>
              )}
              <Button disabled={!error} onClick={() => runImport(outcome)}>
                {importing && (
                  <Loader2
                    className="h-4 w-4 mr-2 animate-spin"
                    aria-hidden="true"
                  />
                )}
                {importing
                  ? __("Importing...", "eventkoi-lite")
                  : __("Try again", "eventkoi-lite")}
              </Button>
            </>
          )}

          {step === "done" && (
            <>
              <Button variant="outline" onClick={reset}>
                {__("Import another file", "eventkoi-lite")}
              </Button>
              <Button
                onClick={() => {
                  handleOpenChange(false);
                  onViewEvents?.();
                }}
              >
                {__("View events", "eventkoi-lite")}
              </Button>
            </>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

function Field({ id, label, required, hint, children }) {
  return (
    <div className="flex min-w-0 flex-col gap-2">
      <Label htmlFor={id}>
        {label}
        {required && (
          <span className="font-normal text-muted-foreground">
            {" "}
            {__("(required)", "eventkoi-lite")}
          </span>
        )}
      </Label>
      {children}
      {hint && (
        <p
          className={cn(
            "truncate text-xs text-muted-foreground",
            // Keeps rows even in two columns; a single column has no need.
            hint === "\u00a0" && "hidden sm:block"
          )}
        >
          {hint}
        </p>
      )}
    </div>
  );
}

function ColumnSelect({
  id,
  label,
  required,
  file,
  value,
  disabled,
  onChange,
}) {
  const example =
    value === undefined
      ? ""
      : file.rows.find(({ cells }) => (cells[value] || "").trim())?.cells[value];

  return (
    <Field
      id={id}
      label={label}
      required={required}
      hint={
        value === undefined
          ? "\u00a0"
          : example
            ? sprintf(
                /* translators: %s: a value from the file. */
                __("Example: %s", "eventkoi-lite"),
                example.replace(/\s+/g, " ").trim().slice(0, 80)
              )
            : __("This column is empty.", "eventkoi-lite")
      }
    >
      <Select
        value={value === undefined ? NONE : String(value)}
        onValueChange={onChange}
        disabled={disabled}
      >
        <SelectTrigger id={id}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={NONE}>{__("Not in the file", "eventkoi-lite")}</SelectItem>
          {file.headers.map((header, index) => (
            <SelectItem key={index} value={String(index)}>
              {header ||
                sprintf(
                  /* translators: %d: column number. */
                  __("Column %d", "eventkoi-lite"),
                  index + 1
                )}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </Field>
  );
}

const STATUS = {
  new: { label: __("Ready", "eventkoi-lite"), className: "text-green-700" },
  exists: {
    label: __("Already imported", "eventkoi-lite"),
    className: "text-muted-foreground",
  },
  duplicate: {
    label: __("Repeated row", "eventkoi-lite"),
    className: "text-muted-foreground",
  },
  error: {
    label: __("Not imported", "eventkoi-lite"),
    className: "text-destructive",
  },
};

function RowList({ rows }) {
  return (
    <ul
      className="m-0 max-h-[45vh] divide-y overflow-y-auto border-y"
      tabIndex={0}
      aria-label={__("Events in the file", "eventkoi-lite")}
    >
      {rows.map((row, index) => (
        <li
          key={index}
          className="m-0 flex items-start justify-between gap-4 py-3 pe-3"
        >
          <div className="min-w-0 [overflow-wrap:anywhere]">
            <p className="text-sm font-medium">
              {row.title || __("No title", "eventkoi-lite")}
            </p>
            {row.when && (
              <p className="mt-0.5 text-xs text-muted-foreground">{row.when}</p>
            )}
            {row.location && (
              <p className="mt-0.5 text-xs text-muted-foreground">
                {row.location}
              </p>
            )}
            {row.message && (
              <p className="mt-0.5 text-xs text-destructive">{row.message}</p>
            )}
            {row.status === "new" &&
              row.warnings?.map((warning) => (
                <p key={warning} className="mt-0.5 text-xs text-amber-700">
                  {warning}
                </p>
              ))}
          </div>
          <div className="flex-shrink-0 text-end">
            <p className={cn("text-xs font-medium", STATUS[row.status].className)}>
              {STATUS[row.status].label}
            </p>
            <p className="mt-0.5 text-xs text-muted-foreground">
              {sprintf(
                /* translators: %d: row number in the spreadsheet. */
                __("Row %d", "eventkoi-lite"),
                row.row
              )}
            </p>
          </div>
        </li>
      ))}
    </ul>
  );
}
