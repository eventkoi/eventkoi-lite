"use client";

import { __, _n, sprintf } from "@wordpress/i18n";
import { useEffect, useMemo, useState } from "react";
import { decodeEntities } from "@wordpress/html-entities";
import { createRoot } from "react-dom/client";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogBody,
  DialogContent,
  DialogDescription,
  DialogHeader,
  dialogSheetClass,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { Skeleton } from "@/components/ui/skeleton";
import { cn } from "@/lib/utils";
import { resolvePublicRestUrl } from "@/lib/public-api";
import ErrorBoundary from "@/components/ErrorBoundary";

function getInstanceTsFromDom(el) {
  const attr = el.getAttribute("data-instance-ts");
  if (attr && !Number.isNaN(Number(attr))) {
    return Number(attr);
  }

  if (typeof window !== "undefined") {
    const params = new URLSearchParams(window.location.search);
    const instanceParam = params.get("instance");
    if (instanceParam && !Number.isNaN(Number(instanceParam))) {
      return Number(instanceParam);
    }
  }

  return 0;
}

function RsvpWidget({ eventId, instanceTs, mountEl }) {
  const prefillName = window.eventkoi_params?.rsvp_user?.name || "";
  const prefillEmail = window.eventkoi_params?.rsvp_user?.email || "";
  const [summary, setSummary] = useState(null);
  // The event's own questions come with its RSVP data. The page-level list is
  // only right on the event's own page, so it is the fallback.
  const customFields = Array.isArray(summary?.fields)
    ? summary.fields
    : Array.isArray(window.eventkoi_params?.rsvp_fields)
      ? window.eventkoi_params.rsvp_fields
      : [];
  const showNameField = window.eventkoi_params?.rsvp_show_name !== false;
  const [fieldValues, setFieldValues] = useState({});
  const customFieldKeys = customFields.map((field) => field.key).join("|");
  useEffect(() => {
    const user = window.eventkoi_params?.rsvp_user || {};
    setFieldValues((prev) => {
      const next = { ...prev };
      customFields.forEach((field) => {
        if (next[field.key] === undefined) {
          next[field.key] =
            field.key === "first_name" || field.key === "last_name"
              ? user[field.key] || ""
              : "";
        }
      });
      return next;
    });
  }, [customFieldKeys]);
  const [status, setStatus] = useState("going");
  const [name, setName] = useState(prefillName);
  const [email, setEmail] = useState(prefillEmail);
  const [guests, setGuests] = useState("");
  // Who each guest is, in seat order, plus whether they get their own email.
  const [guestDetails, setGuestDetails] = useState([]);
  const [emailGuests, setEmailGuests] = useState(false);
  const [open, setOpen] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [message, setMessage] = useState(null);
  const [error, setError] = useState(null);
  const [formError, setFormError] = useState(null);
  const [emailInvalid, setEmailInvalid] = useState(false);
  const [isRemoved, setIsRemoved] = useState(false);
  const [hasRsvp, setHasRsvp] = useState(false);
  const [checkinToken, setCheckinToken] = useState(null);
  const [rsvpStatus, setRsvpStatus] = useState(null);
  const [prefilledFromToken, setPrefilledFromToken] = useState(false);

  const fetchSummary = async () => {
    if (!eventId) return;

    const params = new URLSearchParams({ event_id: String(eventId) });
    if (instanceTs) {
      params.set("instance_ts", String(instanceTs));
    }
    const rsvpToken = new URLSearchParams(window.location.search).get(
      "eventkoi_rsvp"
    );
    if (rsvpToken) {
      params.set("eventkoi_rsvp", rsvpToken);
    }
    try {
      const res = await fetch(
        resolvePublicRestUrl(`/rsvp/summary?${params.toString()}`),
        {
        headers: {
          "X-WP-Nonce": window.eventkoi_params?.nonce || "",
        },
        }
      );
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || "Unable to load RSVP data.");
      }
      setSummary(data);
    } catch (err) {
      setError(err?.message || "Unable to load RSVP data.");
    }
  };

  useEffect(() => {
    fetchSummary();
  }, [eventId, instanceTs]);

  const statusOptions = [
    { value: "going", label: __("Going", "eventkoi-lite") },
    { value: "maybe", label: __("Maybe", "eventkoi-lite") },
    { value: "not_going", label: __("Not going", "eventkoi-lite") },
  ];

  const statusLabels = statusOptions.reduce((acc, option) => {
    acc[option.value] = option.label;
    return acc;
  }, {});

  const rsvpData = summary?.rsvp || null;

  useEffect(() => {
    if (!summary || !rsvpData || prefilledFromToken) return;

    setHasRsvp(true);
    setCheckinToken(rsvpData.checkin_token || null);
    setRsvpStatus(rsvpData.status || null);

    if (rsvpData.name && rsvpData.name !== name) {
      setName(rsvpData.name);
    }
    if (rsvpData.email && rsvpData.email !== email) {
      setEmail(rsvpData.email);
    }
    if (typeof rsvpData.guests === "number") {
      setGuests(String(rsvpData.guests));
    }
    if (Array.isArray(rsvpData.guest_details)) {
      setGuestDetails(
        rsvpData.guest_details.map((g) => ({
          name: String(g?.name || ""),
          email: String(g?.email || ""),
        })),
      );
    }
    setEmailGuests(!!rsvpData.email_guests);
    if (rsvpData.fields && typeof rsvpData.fields === "object") {
      setFieldValues((prev) => ({ ...prev, ...rsvpData.fields }));
    }
    if (rsvpData.status) {
      setStatus(rsvpData.status);
    }

    if (rsvpData.status) {
      setMessage(
        sprintf(
          /* translators: %s: RSVP status */
          __("Your RSVP: %s", "eventkoi-lite"),
          statusLabels[rsvpData.status] || rsvpData.status
        )
      );
    }
    setPrefilledFromToken(true);
  }, [summary, rsvpData, prefilledFromToken, name, email, statusLabels]);

  const allowGuests = summary?.allow_guests;
  const maxGuests = summary?.max_guests || 0;
  const guestDetailsMode = ["optional", "required"].includes(summary?.guest_details)
    ? summary.guest_details
    : "off";
  const guestEmailRequired =
    guestDetailsMode !== "off" && !!summary?.guest_email_required;
  const capacity = summary?.capacity || 0;
  const showCount = summary?.show_count !== false;
  const showRemaining = summary?.show_remaining !== false;
  const showRemainingStat = showRemaining && capacity > 0;
  const showStats = showCount || showRemainingStat;
  const isEnabled = summary?.rsvp_enabled !== false;
  const eventTitle = decodeEntities(summary?.event_title || "");
  const allowEdit = summary?.allow_edit !== false;
  const eventEnded = summary?.event_ended === true;
  const windowState = summary?.is_open || { open: true, reason: "" };
  const windowOpen = windowState.open !== false;
  const windowClosedReason = windowOpen ? "" : windowState.reason || "closed";
  const opensSoon =
    !windowOpen &&
    windowClosedReason === "not_started" &&
    summary?.sale_start
      ? (() => {
          const startMs = Date.parse(
            String(summary.sale_start).replace(" ", "T") + "Z"
          );
          if (Number.isNaN(startMs)) return false;
          const diffMs = startMs - Date.now();
          return diffMs > 0 && diffMs <= 24 * 60 * 60 * 1000;
        })()
      : false;

  const used = Number(summary?.summary?.used || 0);
  const goingCount = Number.isFinite(Number(summary?.summary?.used))
    ? Number(summary.summary.used)
    : Number(summary?.summary?.going || 0);
  const currentSeatUsage =
    rsvpData && rsvpData.status === "going"
      ? 1 + (Number(rsvpData.guests) || 0)
      : 0;
  const remaining = capacity > 0 ? Math.max(capacity - used, 0) : null;
  const remainingForGuests =
    capacity > 0
      ? Math.max(capacity - used + currentSeatUsage - 1, 0)
      : null;
  const effectiveMaxGuests = maxGuests > 0 ? maxGuests : null;
  const maxGuestsAllowed =
    capacity > 0
      ? effectiveMaxGuests !== null
        ? Math.min(effectiveMaxGuests, remainingForGuests ?? 0)
        : remainingForGuests
      : effectiveMaxGuests;
  const isFull =
    capacity > 0 &&
    remaining === 0 &&
    (!hasRsvp || rsvpStatus !== "going");

  // Closed = window over OR capacity full while the event itself hasn't ended.
  const isClosed =
    !eventEnded && (!windowOpen ? windowClosedReason !== "not_started" : isFull);

  const guestsValue = useMemo(() => {
    if (!allowGuests || status !== "going") return 0;
    if (maxGuestsAllowed === null || typeof maxGuestsAllowed === "undefined") {
      return guests;
    }
    return Math.min(Number(guests) || 0, maxGuestsAllowed);
  }, [allowGuests, status, guests, maxGuestsAllowed]);

  const guestSeatCount = Math.max(0, Number(guestsValue) || 0);
  const collectGuestDetails = guestDetailsMode !== "off" && guestSeatCount > 0;
  const guestEntries = Array.from({ length: guestSeatCount }, (_, i) => ({
    name: String(guestDetails[i]?.name || ""),
    email: String(guestDetails[i]?.email || ""),
  }));
  const setGuestField = (index, field, value) =>
    setGuestDetails((prev) => {
      const next = guestEntries.map((g, i) => ({ ...(prev[i] || g) }));
      next[index] = { ...(next[index] || { name: "", email: "" }), [field]: value };
      return next;
    });
  const isValidEmail = (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
  const guestValidationError = (() => {
    if (!collectGuestDetails) return null;
    if (
      guestDetailsMode === "required" &&
      guestEntries.some((g) => g.name.trim() === "")
    ) {
      return __("Please enter a name for each guest.", "eventkoi-lite");
    }
    if (guestEmailRequired && guestEntries.some((g) => g.email.trim() === "")) {
      return __("Please enter an email address for each guest.", "eventkoi-lite");
    }
    if (guestEntries.some((g) => g.email.trim() !== "" && !isValidEmail(g.email.trim()))) {
      return __("Please enter a valid email address for each guest.", "eventkoi-lite");
    }
    if (emailGuests && guestEntries.some((g) => g.email.trim() === "")) {
      return __(
        "Add an email address for each guest to send them their own confirmation.",
        "eventkoi-lite",
      );
    }
    if (emailGuests) {
      const seen = new Set([String(email || "").trim().toLowerCase()]);
      for (const g of guestEntries) {
        const value = g.email.trim().toLowerCase();
        if (value && seen.has(value)) {
          return __(
            "Each guest needs their own email address to get their own confirmation.",
            "eventkoi-lite",
          );
        }
        if (value) seen.add(value);
      }
    }
    return null;
  })();

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitting(true);
    setError(null);
    setFormError(null);
    setMessage(null);

    // Browsers accept "a@b", the site does not.
    if (!isValidEmail(String(email || "").trim())) {
      setEmailInvalid(true);
      setFormError(__("Please enter a valid email address.", "eventkoi-lite"));
      setSubmitting(false);
      document.getElementById("eventkoi-rsvp-email")?.focus();
      return;
    }

    if (guestValidationError) {
      setFormError(guestValidationError);
      setSubmitting(false);
      return;
    }

    try {
      const payload = {
        event_id: eventId,
        instance_ts: instanceTs || 0,
        name,
        email,
        status,
        guests: guestsValue,
        fields: fieldValues,
        ...(checkinToken ? { checkin_token: checkinToken } : {}),
        ...(collectGuestDetails
          ? {
              guest_details: guestEntries.map((g) => ({
                name: g.name.trim(),
                email: g.email.trim(),
              })),
              email_guests: emailGuests,
            }
          : {}),
      };

      const res = await fetch(resolvePublicRestUrl("/rsvp"), {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-WP-Nonce": window.eventkoi_params?.nonce || "",
        },
        body: JSON.stringify(payload),
      });

      const data = await res.json();
      if (!res.ok) {
        throw new Error(
          data?.message || data?.error || "Unable to submit RSVP."
        );
      }

      const responseToken = data?.checkin_token || null;
      setMessage(
        sprintf(
          /* translators: %s: RSVP status */
          __("Your RSVP: %s", "eventkoi-lite"),
          statusLabels[status] || status
        )
      );
      setCheckinToken(responseToken);
      setHasRsvp(true);
      setRsvpStatus(status);
      setOpen(false);
      fetchSummary();
    } catch (err) {
      setFormError(err?.message || "Unable to submit RSVP.");
    } finally {
      setSubmitting(false);
    }
  };

  useEffect(() => {
    if (isRemoved || !mountEl) return;

    const removeMount = () => {
      const wrapper = mountEl.closest(".eventkoi-front");
      if (wrapper) {
        wrapper.remove();
      } else {
        mountEl.remove();
      }
      setIsRemoved(true);
    };

    if (summary && !isEnabled) {
      removeMount();
      return;
    }

    if (error) {
      const normalized = String(error).toLowerCase();
      if (
        normalized.includes("invalid event") ||
        normalized.includes("missing event instance")
      ) {
        removeMount();
      }
    }
  }, [summary, isEnabled, error, mountEl, isRemoved]);

  if (!eventId) {
    return null;
  }

  if (!summary && !error) {
    return (
      <div className="eventkoi-rsvp__loading flex flex-col gap-2">
        <Skeleton className="h-3 w-48 rounded-md" />
        <Skeleton className="h-3 w-32 rounded-md" />
      </div>
    );
  }

  if (!summary && error) {
    const normalized = String(error).toLowerCase();
    if (
      normalized.includes("invalid event") ||
      normalized.includes("missing event instance")
    ) {
      return null;
    }
    return (
      <div className="eventkoi-rsvp__error text-sm text-destructive">
        {error}
      </div>
    );
  }

  if (summary && !isEnabled) {
    return null;
  }

  const isEventPage =
    typeof document !== "undefined" &&
    document.body?.classList?.contains("single-eventkoi_event");

  return (
    <div className="eventkoi-rsvp__widget flex flex-col gap-6">
      {!isEventPage && eventTitle ? (
        <div className="text-2xl font-semibold text-foreground -mb-2">
          {eventTitle}
        </div>
      ) : null}
      {showStats && (
        <div className="rounded-[10px] border border-border bg-card px-4 py-3">
          <div
            className={cn(
              "grid gap-4 text-center",
              showCount && showRemainingStat ? "grid-cols-2" : "grid-cols-1"
            )}
          >
            {showCount && (
              <div className="flex flex-col gap-1">
                <div className="text-4xl font-semibold text-foreground tabular-nums">
                  {goingCount}
                </div>
                <div className="text-sm font-medium text-muted-foreground">
                  {__("Going", "eventkoi-lite")}
                </div>
              </div>
            )}
            {showRemainingStat && (
              <div
                className={cn(
                  "flex flex-col gap-1",
                  showCount && "border-s border-border ps-4"
                )}
              >
                <div className="text-4xl font-semibold text-foreground tabular-nums">
                  {capacity > 0 ? remaining : "—"}
                </div>
                <div className="text-sm font-medium text-muted-foreground">
                  {__("Remaining", "eventkoi-lite")}
                </div>
              </div>
            )}
          </div>
          {capacity > 0 && showRemaining && (
            <div className="mt-4">
              <div className="relative h-2 w-full overflow-hidden rounded-full bg-ring/10">
                <div
                  className="h-full bg-primary transition-all"
                  style={{
                    width: `${capacity ? Math.min((used / capacity) * 100, 100) : 0}%`,
                  }}
                />
              </div>
            </div>
          )}
        </div>
      )}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogTrigger asChild>
          <Button
            type="button"
            className="h-11 text-base font-semibold"
            onClick={() => setOpen(true)}
            disabled={
              submitting ||
              eventEnded ||
              isClosed ||
              !windowOpen ||
              (!allowEdit && hasRsvp)
            }
            variant={
              submitting ||
              eventEnded ||
              isClosed ||
              !windowOpen ||
              (!allowEdit && hasRsvp)
                ? "secondary"
                : "default"
            }
          >
            {eventEnded
              ? __("Event ended", "eventkoi-lite")
              : isClosed
                ? __("RSVP: Closed", "eventkoi-lite")
                : !windowOpen
                  ? opensSoon
                    ? __("RSVP opens soon", "eventkoi-lite")
                    : __("RSVP not yet open", "eventkoi-lite")
                  : hasRsvp && allowEdit
                    ? __("Edit RSVP", "eventkoi-lite")
                    : __("RSVP", "eventkoi-lite")}
          </Button>
        </DialogTrigger>
        <DialogContent
          className={`eventkoi-front ${dialogSheetClass} sm:max-w-[480px]`}
        >
          <DialogHeader className="flex-none space-y-1 p-5 pe-12 text-start sm:p-6 sm:pe-12">
            <DialogTitle>
              {eventTitle
                ? sprintf(
                    /* translators: %s: event title */
                    __("RSVP for %s", "eventkoi-lite"),
                    eventTitle
                  )
                : __("RSVP", "eventkoi-lite")}
            </DialogTitle>
            <DialogDescription>
              {__("Let us know you're coming.", "eventkoi-lite")}
            </DialogDescription>
          </DialogHeader>
          <form
            className="flex min-h-0 flex-1 flex-col overflow-hidden"
            onSubmit={handleSubmit}
          >
            <DialogBody className="grid content-start gap-4 px-5 pb-5 sm:px-6">
            {formError && (
              <div className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-[#b32d2e]" role="alert">
                {formError}
              </div>
            )}
            <p className="m-0 text-xs text-muted-foreground">
              {__("Fields marked with an asterisk (*) are required.", "eventkoi-lite")}
            </p>
            {showNameField && (
              <div className="grid gap-2">
                <Label htmlFor="eventkoi-rsvp-name">
                  {__("Name", "eventkoi-lite")}
                  <span aria-hidden="true" className="text-destructive"> *</span>
                </Label>
                <Input
                  id="eventkoi-rsvp-name"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  autoComplete="name"
                  required
                />
              </div>
            )}
            <div className="grid gap-2">
              <Label htmlFor="eventkoi-rsvp-email">
                {__("Email", "eventkoi-lite")}
                <span aria-hidden="true" className="text-destructive"> *</span>
              </Label>
              <Input
                id="eventkoi-rsvp-email"
                type="email"
                value={email}
                onChange={(e) => {
                  setEmail(e.target.value);
                  if (emailInvalid) {
                    setEmailInvalid(false);
                    setFormError(null);
                  }
                }}
                aria-invalid={emailInvalid || undefined}
                className={emailInvalid ? "border-destructive focus-visible:ring-destructive" : undefined}
                autoComplete="email"
                required
              />
            </div>
            {customFields.map((field) => {
              const fieldId = `eventkoi-rsvp-field-${field.key}`;
              const value = fieldValues[field.key] ?? "";
              const setValue = (next) =>
                setFieldValues((prev) => ({ ...prev, [field.key]: next }));

              if (field.type === "checkbox") {
                return (
                  <Label
                    key={field.key}
                    htmlFor={fieldId}
                    className="flex items-center gap-2 text-sm font-normal cursor-pointer"
                  >
                    <Checkbox
                      id={fieldId}
                      checked={!!value}
                      required={field.required}
                      onCheckedChange={(checked) =>
                        setValue(checked ? "1" : "")
                      }
                    />
                    {field.label}
                  </Label>
                );
              }

              return (
                <div key={field.key} className="grid gap-2">
                  <Label htmlFor={fieldId}>{field.label}</Label>
                  {field.type === "textarea" ? (
                    <Textarea
                      id={fieldId}
                      value={value}
                      placeholder={field.placeholder || undefined}
                      required={field.required}
                      onChange={(e) => setValue(e.target.value)}
                    />
                  ) : field.type === "select" ? (
                    <select
                      id={fieldId}
                      value={value}
                      required={field.required}
                      onChange={(e) => setValue(e.target.value)}
                      className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-base sm:text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                      <option value="">
                        {field.placeholder || __("Select...", "eventkoi-lite")}
                      </option>
                      {(field.options || []).map((option) => (
                        <option key={option} value={option}>
                          {option}
                        </option>
                      ))}
                    </select>
                  ) : (
                    <Input
                      id={fieldId}
                      type={field.type === "text" ? undefined : field.type}
                      value={value}
                      placeholder={field.placeholder || undefined}
                      required={field.required}
                      onChange={(e) => setValue(e.target.value)}
                    />
                  )}
                </div>
              );
            })}
            <div className="grid gap-2">
              <Label id="eventkoi-rsvp-status-label">
                {__("Status", "eventkoi-lite")}
              </Label>
              <RadioGroup
                value={status}
                onValueChange={setStatus}
                aria-labelledby="eventkoi-rsvp-status-label"
                className="flex flex-wrap gap-4"
              >
                {statusOptions.map((option) => (
                  <Label
                    key={option.value}
                    className={cn(
                      "flex items-center gap-2 text-sm font-normal cursor-pointer"
                    )}
                  >
                    <RadioGroupItem value={option.value} />
                    {option.label}
                  </Label>
                ))}
              </RadioGroup>
            </div>
            {allowGuests && status === "going" && (
              <div className="grid gap-2">
                <Label htmlFor="eventkoi-rsvp-guests">
                  {__("Guests", "eventkoi-lite")}
                </Label>
                <Input
                  id="eventkoi-rsvp-guests"
                  type="number"
                  min="0"
                  max={
                    typeof maxGuestsAllowed === "number"
                      ? maxGuestsAllowed
                      : undefined
                  }
                  value={guests}
                  placeholder={
                    typeof maxGuestsAllowed === "number"
                      ? sprintf(
                          /* translators: %d: maximum guests */
                          __("Max %d", "eventkoi-lite"),
                          maxGuestsAllowed
                        )
                      : undefined
                  }
                  onChange={(e) => {
                    const rawValue = e.target.value;
                    if (rawValue === "") {
                      setGuests("");
                      return;
                    }
                    const nextValue = Math.max(0, Number(rawValue) || 0);
                    const clamped =
                      typeof maxGuestsAllowed === "number"
                        ? Math.min(nextValue, maxGuestsAllowed)
                        : nextValue;
                    setGuests(clamped);
                  }}
                />
                {typeof maxGuestsAllowed === "number" && (
                  <div className="text-xs text-muted-foreground">
                    {sprintf(
                      /* translators: %d: maximum number of guests */
                      _n(
                        "Max %d guest",
                        "Max %d guests",
                        maxGuestsAllowed,
                        "eventkoi-lite"
                      ),
                      maxGuestsAllowed
                    )}
                  </div>
                )}
              </div>
            )}
            {collectGuestDetails && (
              <div className="grid gap-3">
                <div className="text-xs text-muted-foreground">
                  {guestDetailsMode === "required" && guestEmailRequired
                    ? __("Enter the name and email address of each guest.", "eventkoi-lite")
                    : guestDetailsMode === "required"
                      ? __("Enter the name of each guest.", "eventkoi-lite")
                      : guestEmailRequired
                        ? __("Enter the email address of each guest.", "eventkoi-lite")
                        : __("Optional. Tell us who your guests are.", "eventkoi-lite")}
                </div>
                {guestEntries.map((guest, index) => (
                  <div
                    key={index}
                    className="grid gap-3 rounded-md border border-border p-4"
                  >
                    <div className="text-[13px] font-medium text-foreground">
                      {sprintf(
                        /* translators: %d: guest number */
                        __("Guest %d", "eventkoi-lite"),
                        index + 1,
                      )}
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                      <div className="grid gap-2">
                        <Label htmlFor={`eventkoi-rsvp-guest-${index}-name`}>
                          {__("Name", "eventkoi-lite")}
                          {guestDetailsMode === "required" ? (
                            <span aria-hidden="true" className="text-destructive"> *</span>
                          ) : null}
                        </Label>
                        <Input
                          id={`eventkoi-rsvp-guest-${index}-name`}
                          value={guest.name}
                          required={guestDetailsMode === "required"}
                          onChange={(e) => setGuestField(index, "name", e.target.value)}
                        />
                      </div>
                      <div className="grid gap-2">
                        <Label htmlFor={`eventkoi-rsvp-guest-${index}-email`}>
                          {__("Email", "eventkoi-lite")}
                          {guestEmailRequired ? (
                            <span aria-hidden="true" className="text-destructive"> *</span>
                          ) : null}
                        </Label>
                        <Input
                          id={`eventkoi-rsvp-guest-${index}-email`}
                          type="email"
                          value={guest.email}
                          required={guestEmailRequired}
                          onChange={(e) => setGuestField(index, "email", e.target.value)}
                        />
                      </div>
                    </div>
                  </div>
                ))}
                <Label className="flex items-start gap-2.5 text-xs font-normal leading-relaxed text-muted-foreground cursor-pointer">
                  <input
                    type="checkbox"
                    checked={emailGuests}
                    onChange={(e) => setEmailGuests(e.target.checked)}
                    className="mt-0.5 size-4 shrink-0 rounded border-input"
                  />
                  <span>
                    {__(
                      "Email each guest their own confirmation and check-in code.",
                      "eventkoi-lite",
                    )}
                  </span>
                </Label>
              </div>
            )}
            </DialogBody>
            <div className="flex-none border-t border-border bg-background px-5 py-4 sm:px-6">
              <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={submitting}>
                  {submitting
                    ? __("Submitting...", "eventkoi-lite")
                    : __("Submit RSVP", "eventkoi-lite")}
                </Button>
                <Button
                  type="button"
                  variant="link"
                  onClick={() => setOpen(false)}
                >
                  {__("Cancel", "eventkoi-lite")}
                </Button>
              </div>
            </div>
          </form>
        </DialogContent>
      </Dialog>

      {error && <div className="text-sm text-destructive">{error}</div>}
      <div className="flex flex-col gap-2">
        {isFull && !hasRsvp && (
          <div className="text-sm font-normal text-foreground">
            {__("This event is fully booked.", "eventkoi-lite")}
          </div>
        )}
        {message && <div className="text-sm text-foreground">{message}</div>}
        {rsvpStatus === "going" && checkinToken && (
          <div className="text-sm text-foreground">
            {__("Check-in code:", "eventkoi-lite")}{" "}
            <span className="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-sm font-semibold text-foreground">
              {checkinToken}
            </span>
          </div>
        )}
      </div>
    </div>
  );
}

document.querySelectorAll(".eventkoi-rsvp").forEach((el) => {
  const eventId = Number(el.getAttribute("data-event-id")) || 0;
  const instanceTs = getInstanceTsFromDom(el);
  const root = createRoot(el);
  root.render(
    <ErrorBoundary>
      <RsvpWidget eventId={eventId} instanceTs={instanceTs} mountEl={el} />
    </ErrorBoundary>
  );
});
