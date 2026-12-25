"use client";

import { __, _n, sprintf } from "@wordpress/i18n";
import { useEffect, useId, useMemo, useRef, useState } from "react";
import { createRoot } from "react-dom/client";
import {
  Calendar,
  CheckCircle2,
  Loader2,
  MapPin,
  Minus,
  Plus,
  Ticket,
  X,
} from "lucide-react";
import { decodeEntities } from "@wordpress/html-entities";
import { DateTime } from "luxon";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogBody,
  DialogContent,
  DialogDescription,
  DialogHeader,
  dialogSheetClass,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  buildTimeline,
  normalizeTimeZone,
  safeNormalizeTimeZone,
  toWpDate,
  wpToLuxonFormat,
} from "@/lib/date-utils";
import publicApi, { resolvePublicRestUrl } from "@/lib/public-api";
import ErrorBoundary from "@/components/ErrorBoundary";
import { toLocaleTag } from "@/lib/locale-tag";
import { localizeMeridiem } from "@/lib/meridiem";
import { revealCheckoutNotice } from "./reveal-checkout-notice";

/**
 * Message a buyer can act on. Errors we raise and errors the server explains
 * are shown as they are, browser and server jargon is not.
 */

// The places held by this tab's last checkout. A buyer who comes back without
// paying sends it along, so their own hold does not count against them.
const holdKey = (eventId) => `eventkoi_hold_${eventId}`;

const readHold = (eventId) => {
  try {
    return window.sessionStorage.getItem(holdKey(eventId)) || "";
  } catch (e) {
    return "";
  }
};

const saveHold = (eventId, holdId) => {
  try {
    if (holdId) window.sessionStorage.setItem(holdKey(eventId), holdId);
  } catch (e) {
    // Storage is blocked: the hold simply runs out on its own.
  }
};

const getCheckoutErrorMessage = (err) => {
  if (err instanceof TypeError) {
    return __(
      "We could not connect. Check your internet connection and try again.",
      "eventkoi-lite",
    );
  }

  const serverMessage = String(err?.response?.message || "").trim();
  if (serverMessage && !serverMessage.includes("<")) {
    return serverMessage;
  }

  if (err?.message && !err.status && !(err instanceof SyntaxError)) {
    return err.message;
  }

  return __("Something went wrong. Please try again.", "eventkoi-lite");
};

function getSiteTimezone() {
  const params = typeof eventkoi_params !== "undefined" ? window.eventkoi_params : {};
  const normalized = normalizeTimeZone(
    params?.timezone_string ||
      params?.timezone_override ||
      params?.timezone ||
      "UTC",
  );

  return DateTime.now().setZone(normalized).isValid ? normalized : "UTC";
}

function getEventDisplayTimezone(event = {}) {
  const params = typeof eventkoi_params !== "undefined" ? window.eventkoi_params : {};

  if (
    params?.auto_detect_timezone === true ||
    params?.auto_detect_timezone === 1 ||
    params?.auto_detect_timezone === "1" ||
    params?.auto_detect_timezone === "true"
  ) {
    return "local";
  }

  return safeNormalizeTimeZone(
    event?.timezone ||
      params?.timezone_string ||
      params?.timezone_override ||
      params?.timezone ||
      "UTC",
  );
}

function parseUtcDateTime(value) {
  if (!value) return null;

  if (typeof value === "number") {
    const dt = DateTime.fromMillis(value, { zone: "UTC" });
    return dt.isValid ? dt : null;
  }

  const raw = String(value).trim();
  let dt = DateTime.fromISO(raw.replace(" ", "T"), { zone: "UTC" });

  if (!dt.isValid) {
    dt = DateTime.fromSQL(raw, { zone: "UTC" });
  }

  return dt.isValid ? dt : null;
}

function formatTicketSaleDateTime(value) {
  const params = typeof eventkoi_params !== "undefined" ? window.eventkoi_params : {};
  const locale = toLocaleTag(params.locale);
  const timePreference = params.time_format || "12";
  const wpDateFormat = params.date_format || "F j, Y";
  const wpTimeFormat =
    params.time_format_string || (timePreference === "24" ? "H:i" : "g:i a");

  const dt = parseUtcDateTime(value)?.setZone(getSiteTimezone()).setLocale(locale);

  if (!dt?.isValid) {
    return null;
  }

  let time = dt.toFormat(wpToLuxonFormat(wpTimeFormat));

  time = localizeMeridiem(time, wpTimeFormat);

  return `${toWpDate(dt, wpToLuxonFormat(wpDateFormat))}, ${time}`;
}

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

function getDateStartSeconds(value) {
  const ms = Date.parse(value);

  if (!Number.isFinite(ms)) {
    return 0;
  }

  return Math.floor(ms / 1000);
}

function getActiveInstance(event = {}, instanceTs = 0) {
  if (!event || typeof event !== "object") return null;

  if (
    event.date_type === "recurring" &&
    instanceTs &&
    !Number.isNaN(Number(instanceTs))
  ) {
    const rule = event.recurrence_rules?.[0];
    if (rule?.start_date) {
      const start = new Date(Number(instanceTs) * 1000);
      const startBase = new Date(rule.start_date);
      const endBase = new Date(rule.end_date || rule.start_date);
      const rawDuration = endBase.getTime() - startBase.getTime();
      // A malformed rule date yields NaN here, which would make the derived
      // end date invalid and throw when serialized below.
      const duration = Number.isFinite(rawDuration)
        ? Math.max(rawDuration, 0)
        : 0;
      const end = new Date(start.getTime() + duration);
      return {
        start_date: start.toISOString(),
        end_date: end.toISOString(),
        all_day: !!rule.all_day,
      };
    }
  }

  if (
    event.date_type === "standard" &&
    Array.isArray(event.event_days) &&
    event.event_days.length
  ) {
    return event.event_days[0];
  }

  if (Array.isArray(event.recurrence_rules) && event.recurrence_rules.length) {
    return event.recurrence_rules[0];
  }

  if (event.start_date) {
    return {
      start_date: event.start_date,
      end_date: event.end_date,
      all_day: !!event.all_day,
    };
  }

  return null;
}

function formatEventDateLine(event = {}, instanceTs = 0) {
  // One ticket covers every date, so the buyer sees all of them.
  if (event.is_package && Array.isArray(event.event_days)) {
    return [...event.event_days]
      .sort(
        (a, b) =>
          getDateStartSeconds(a?.start_date) -
          getDateStartSeconds(b?.start_date),
      )
      .map((day) => formatInstanceDateLine(event, day))
      .filter(Boolean)
      .join("\n");
  }

  return formatInstanceDateLine(event, getActiveInstance(event, instanceTs));
}

function formatInstanceDateLine(event, instance) {
  if (!instance?.start_date) return "";

  const displayEvent = {
    ...event,
    date_type: "standard",
    start: instance.start_date,
    end: instance.end_date || instance.start_date,
    end_real: instance.end_real || "",
    all_day: !!instance.all_day,
    allDay: !!instance.all_day,
    event_days: [instance],
  };

  return (
    buildTimeline(
      displayEvent,
      getEventDisplayTimezone(event),
      window.eventkoi_params?.time_format || "12",
    ) || ""
  );
}

function getRenderedDateScopes(mountEl) {
  if (typeof document === "undefined") return [];

  const scopes = [];
  const closestScope = mountEl?.closest?.(
    "article, main, .entry-content, .wp-block-post-content, .eventkoi, .eventkoi-event",
  );

  if (closestScope) {
    scopes.push(closestScope);
  }

  scopes.push(document);

  return scopes;
}

// A page can list several events, so only take the dates that belong to this
// one. A repeating event sells one date, which comes with its tickets.
function isOwnDate(node, event) {
  const days =
    event?.date_type === "recurring"
      ? [event.active_instance]
      : [event, ...(Array.isArray(event?.event_days) ? event.event_days : [])];
  const own = days
    .map((day) => [
      getDateStartSeconds(day?.start_date),
      getDateStartSeconds(day?.end_date),
    ])
    .filter(([start]) => start);
  if (!own.length) return true;

  const start = getDateStartSeconds(node.getAttribute("data-start"));
  const end = getDateStartSeconds(node.getAttribute("data-end"));

  return own.some(
    ([ownStart, ownEnd]) =>
      ownStart === start && (!end || !ownEnd || ownEnd === end),
  );
}

function getRenderedEventDatetimeText(mountEl = null, instanceTs = 0, event = {}) {
  if (typeof document === "undefined") return "";

  const seen = new Set();
  const rendered = [];

  for (const scope of getRenderedDateScopes(mountEl)) {
    if (!scope || seen.has(scope)) continue;
    seen.add(scope);

    const nodes = scope.querySelectorAll(".ek-datetime[data-start]");
    for (const node of nodes) {
      const startDate = node.getAttribute("data-start") || "";

      if (instanceTs && getDateStartSeconds(startDate) !== Number(instanceTs)) {
        continue;
      }

      if (!instanceTs && !isOwnDate(node, event)) continue;

      // Keep checkout summary aligned with the event details display, but drop
      // the recurring-rule summary. The shopper needs the concrete date(s).
      const clone = node.cloneNode(true);
      clone
        .querySelectorAll(".eventkoi-rule-summary")
        .forEach((n) => n.remove());

      const text = clone.textContent?.replace(/\s+/g, " ").trim() || "";
      if (text && !rendered.includes(text)) {
        rendered.push(text);
      }
    }

    if (rendered.length) {
      return rendered.join("\n");
    }
  }

  return "";
}

function formatEventLocationLine(event = {}) {
  const locations = Array.isArray(event.locations) ? event.locations : [];

  for (const first of locations) {
    const virtualUrl = first?.virtual_url || first?.url || "";
    if (first?.type === "virtual" || first?.type === "online") {
      if (virtualUrl) {
        return virtualUrl;
      }
      continue;
    }

    const address = first?.address || {};
    const cityLine = [
      first?.city || address?.addressLocality,
      first?.state || address?.addressRegion,
      first?.zip || address?.postalCode,
    ]
      .filter(Boolean)
      .join(", ");

    const fromParts = [
      first?.name,
      first?.address1 || address?.streetAddress,
      first?.address2,
      first?.address3,
      cityLine,
      first?.country || address?.addressCountry,
    ]
      .filter(Boolean)
      .join(", ");

    if (fromParts) {
      return fromParts;
    }
  }

  return event.location_line || "";
}

function readCheckoutSuccessFromUrl() {
  if (typeof window === "undefined") {
    return "";
  }

  const url = new URL(window.location.href);
  const hashParams = new URLSearchParams(url.hash.replace(/^#/, ""));
  const checkoutStatus = String(
    url.searchParams.get("ek_checkout") || hashParams.get("ek_checkout") || "",
  );

  if (checkoutStatus !== "success" && checkoutStatus !== "pending") {
    return "";
  }

  if (checkoutStatus === "pending") {
    return "pending";
  }

  const sessionId = String(
    url.searchParams.get("ek_stripe_session_id") ||
      hashParams.get("ek_stripe_session_id") ||
      "",
  ).trim();

  const wcOrderId = String(
    url.searchParams.get("ek_wc_order_id") ||
      hashParams.get("ek_wc_order_id") ||
      "",
  ).trim();

  return wcOrderId ? `wc_${wcOrderId}` : sessionId || "success";
}

function readCheckoutFreeFromUrl() {
  if (typeof window === "undefined") {
    return false;
  }

  const url = new URL(window.location.href);
  const hashParams = new URLSearchParams(url.hash.replace(/^#/, ""));

  return (
    url.searchParams.get("ek_free") === "1" || hashParams.get("ek_free") === "1"
  );
}

function clearCheckoutSuccessFromUrl() {
  if (typeof window === "undefined") {
    return;
  }

  const url = new URL(window.location.href);
  const hashParams = new URLSearchParams(url.hash.replace(/^#/, ""));
  url.searchParams.delete("ek_checkout");
  url.searchParams.delete("ek_stripe_session_id");
  url.searchParams.delete("ek_wc_order_id");
  url.searchParams.delete("ek_free");
  hashParams.delete("ek_free");
  hashParams.delete("ek_checkout");
  hashParams.delete("ek_stripe_session_id");
  hashParams.delete("ek_wc_order_id");
  const nextHash = hashParams.toString();
  window.history.replaceState(
    {},
    "",
    `${url.pathname}${url.search}${nextHash ? `#${nextHash}` : ""}`,
  );
}

const formatPrice = (value, currency = "USD") => {
  const amount = Number(value) || 0;
  try {
    return new Intl.NumberFormat(undefined, {
      style: "currency",
      currency,
      currencyDisplay: "symbol",
      minimumFractionDigits: amount % 1 ? 2 : 0,
      maximumFractionDigits: amount % 1 ? 2 : 0,
    }).format(amount);
  } catch (e) {
    return `${currency} ${amount}`;
  }
};

function isSettingEnabled(value, defaultValue = false) {
  if (value === true || value === 1 || value === "1" || value === "true") {
    return true;
  }

  if (value === false || value === 0 || value === "0" || value === "false") {
    return false;
  }

  return defaultValue;
}

function getTicketLimits(ticket) {
  const remainingCount =
    ticket?.remaining !== null && Number.isFinite(Number(ticket?.remaining))
      ? Number(ticket.remaining)
      : null;
  const maxPerOrderCount = Number(ticket?.max_per_order) || null;
  const maxAllowedQty =
    remainingCount !== null && maxPerOrderCount
      ? Math.min(remainingCount, maxPerOrderCount)
      : remainingCount !== null
        ? remainingCount
        : maxPerOrderCount;

  const soldOut = remainingCount !== null && remainingCount <= 0;
  const saleEnded =
    !ticket?.is_on_sale &&
    !!ticket?.sale_end &&
    Number.isFinite(
      Date.parse(String(ticket.sale_end).replace(" ", "T") + "Z"),
    ) &&
    Date.now() > Date.parse(String(ticket.sale_end).replace(" ", "T") + "Z");
  const saleNotStarted =
    !ticket?.is_on_sale &&
    !soldOut &&
    !saleEnded &&
    !!ticket?.sale_start &&
    Number.isFinite(
      Date.parse(String(ticket.sale_start).replace(" ", "T") + "Z"),
    ) &&
    Date.now() < Date.parse(String(ticket.sale_start).replace(" ", "T") + "Z");
  const unavailable = soldOut || !ticket?.is_on_sale;
  const unavailableLabel = soldOut
    ? __("Sold out", "eventkoi-lite")
    : null;

  return {
    remainingCount,
    maxPerOrderCount,
    maxAllowedQty,
    soldOut,
    saleEnded,
    saleNotStarted,
    unavailable,
    unavailableLabel,
  };
}

function TicketsWidget({ eventId, instanceTs, mountEl }) {
  const idPrefix = useId().replace(/:/g, "");
  const firstNameId = `${idPrefix}-checkout-first-name`;
  const lastNameId = `${idPrefix}-checkout-last-name`;
  const emailId = `${idPrefix}-checkout-email`;
  const firstNameErrorId = `${idPrefix}-checkout-first-name-error`;
  const lastNameErrorId = `${idPrefix}-checkout-last-name-error`;
  const emailHelpId = `${idPrefix}-checkout-email-help`;
  const emailErrorId = `${idPrefix}-checkout-email-error`;
  const checkoutErrorId = `${idPrefix}-checkout-error`;
  const stepTwoHeadingId = `${idPrefix}-checkout-step-two-title`;
  const [data, setData] = useState(null);
  const stepOneCheckoutButtonRef = useRef(null);
  const firstNameInputRef = useRef(null);
  const checkoutFormRef = useRef(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [isDialogOpen, setIsDialogOpen] = useState(false);
  // What had focus when the dialog opened (the button that opened it), so
  // closing can hand focus back to it.
  const dialogReturnFocusRef = useRef(null);
  const [dialogStep, setDialogStep] = useState("tickets");
  const [checkoutError, setCheckoutError] = useState("");
  const [isCheckoutLoading, setIsCheckoutLoading] = useState(false);
  const [checkoutAttempted, setCheckoutAttempted] = useState(false);
  const [termsAccepted, setTermsAccepted] = useState(false);
  const [agreementsAccepted, setAgreementsAccepted] = useState({});
  const [emailTouched, setEmailTouched] = useState(false);
  const [checkoutSuccessSessionId, setCheckoutSuccessSessionId] = useState(
    () => readCheckoutSuccessFromUrl(),
  );
  const checkoutConfirmationSentRef = useRef(false);
  const checkoutNoticeRef = useRef(null);
  const checkoutSuccessFromUrl = readCheckoutSuccessFromUrl();
  const checkoutSuccessValue = checkoutSuccessSessionId || checkoutSuccessFromUrl;
  const [checkoutWasFree] = useState(() => readCheckoutFreeFromUrl());
  const [quantities, setQuantities] = useState({});
  const checkoutCustomFields = Array.isArray(window.eventkoi_params?.checkout_fields)
    ? window.eventkoi_params.checkout_fields
    : [];
  const [checkoutFieldValues, setCheckoutFieldValues] = useState({});
  // Who each ticket is for, keyed "ticketId:seatNumber".
  const [attendees, setAttendees] = useState({});
  const [firstTicketIsBuyer, setFirstTicketIsBuyer] = useState(false);
  const [emailEachAttendee, setEmailEachAttendee] = useState(false);
  const [billing, setBilling] = useState(() => ({
    first_name: String(window.eventkoi_params?.rsvp_user?.first_name || "").trim(),
    last_name: String(window.eventkoi_params?.rsvp_user?.last_name || "").trim(),
    email: String(window.eventkoi_params?.rsvp_user?.email || "").trim(),
  }));

  useEffect(() => {
    if (!eventId) return;

    const params = new URLSearchParams();
    if (instanceTs) {
      params.set("instance_ts", String(instanceTs));
    }
    const previousHold = readHold(eventId);
    if (previousHold) params.set("previous_hold", previousHold);

    const fetchTickets = async () => {
      try {
        setLoading(true);
        const res = await publicApi({
          path: resolvePublicRestUrl(
            `/events/${eventId}/tickets/public?${params.toString()}`,
          ),
        });
        setData(res);
      } catch (err) {
        setError(
          err?.message ||
            err?.response?.message ||
            __("Unable to load tickets.", "eventkoi-lite"),
        );
      } finally {
        setLoading(false);
      }
    };

    fetchTickets();
  }, [eventId, instanceTs]);

  useEffect(() => {
    if (!mountEl || !data) return;

    if (data.attendance_mode !== "tickets") {
      const wrapper = mountEl.closest(".eventkoi-front");
      if (wrapper) {
        wrapper.remove();
      } else {
        mountEl.remove();
      }
    }
  }, [data, mountEl]);

  const tickets = useMemo(
    () => (Array.isArray(data?.tickets) ? data.tickets : []),
    [data],
  );
  const showRemainingTickets = data?.tickets_show_remaining !== false;
  const eventTermsConditions = String(
    data?.tickets_terms_conditions || ""
  ).trim();
  const eventTermsRequired =
    eventTermsConditions !== "" && !!data?.tickets_terms_conditions_required;
  const eventAgreements = Array.isArray(data?.tickets_agreements)
    ? data.tickets_agreements.filter((item) =>
        String(item?.text || "").trim(),
      )
    : [];
  const allRequiredAgreementsAccepted = eventAgreements.every(
    (item) => item.required === false || !!agreementsAccepted[item.id],
  );
  // Split visibility flags; each falls back to the legacy catch-all value
  // for events saved before the toggle became three switches.
  const legacyShowUnavailable = data?.tickets_show_unavailable;
  const showSoldOutTickets = isSettingEnabled(
    data?.tickets_show_sold_out ?? legacyShowUnavailable,
    false,
  );
  const showUpcomingTickets = isSettingEnabled(
    data?.tickets_show_upcoming ?? legacyShowUnavailable,
    false,
  );
  const showEndedTickets = isSettingEnabled(
    data?.tickets_show_ended ?? legacyShowUnavailable,
    false,
  );
  const visibleTickets = useMemo(
    () =>
      tickets.filter((ticket) => {
        const { soldOut, saleNotStarted, saleEnded, unavailable } =
          getTicketLimits(ticket);
        if (!unavailable) return true;
        if (soldOut) return showSoldOutTickets;
        if (saleNotStarted) return showUpcomingTickets;
        return showEndedTickets;
      }),
    [tickets, showSoldOutTickets, showUpcomingTickets, showEndedTickets],
  );
  const soldOutTickets = useMemo(
    () => tickets.filter((ticket) => getTicketLimits(ticket).soldOut),
    [tickets],
  );
  const displayTickets =
    visibleTickets.length > 0 ? visibleTickets : soldOutTickets;

  useEffect(() => {
    if (!displayTickets.length) return;
    setQuantities((prev) => {
      const next = { ...prev };
      displayTickets.forEach((ticket) => {
        const id = String(ticket.id);
        const { maxAllowedQty, unavailable } = getTicketLimits(ticket);
        if (typeof next[id] !== "number") {
          next[id] = 0;
          return;
        }
        if (unavailable) {
          next[id] = 0;
          return;
        }
        if (maxAllowedQty !== null && next[id] > maxAllowedQty) {
          next[id] = maxAllowedQty;
        }
      });
      return next;
    });
  }, [displayTickets]);

  useEffect(() => {
    if (!mountEl) return undefined;
    const openFromOutside = () => {
      const soldOut =
        displayTickets.length > 0 &&
        displayTickets.every((ticket) => getTicketLimits(ticket).soldOut);
      if (!soldOut) {
        setIsDialogOpen(true);
      }
    };
    mountEl.addEventListener("eventkoi:open-tickets", openFromOutside);
    if (mountEl.dataset.eventkoiAutoOpen) {
      // Mounted on demand by a #buy-tickets link: open straight away.
      delete mountEl.dataset.eventkoiAutoOpen;
      openFromOutside();
    }
    return () =>
      mountEl.removeEventListener("eventkoi:open-tickets", openFromOutside);
  }, [mountEl, displayTickets]);

  useEffect(() => {
    if (!isDialogOpen) {
      setDialogStep("tickets");
      setCheckoutError("");
      setIsCheckoutLoading(false);
      setCheckoutAttempted(false);
      setTermsAccepted(false);
      setEmailTouched(false);
    }
  }, [isDialogOpen]);

  useEffect(() => {
    if (typeof window === "undefined") {
      return;
    }

    const successFromUrl = readCheckoutSuccessFromUrl();
    if (!successFromUrl) {
      return;
    }
    setCheckoutSuccessSessionId(successFromUrl);
    clearCheckoutSuccessFromUrl();
  }, []);

  // Coming back from checkout: the result notice is inside the ticket box,
  // which on phones is often below the fold. Bring it into view once the box
  // has rendered.
  useEffect(() => {
    if (loading || !checkoutSuccessValue) {
      return;
    }
    revealCheckoutNotice(checkoutNoticeRef.current);
  }, [loading, checkoutSuccessValue]);

  useEffect(() => {
    const sessionId = String(checkoutSuccessValue || "").trim();
    if (!sessionId || sessionId === "success" || sessionId === "pending" || checkoutConfirmationSentRef.current) {
      return;
    }

    checkoutConfirmationSentRef.current = true;
    let cancelled = false;

    const sendConfirmation = () => {
      if (cancelled) return;
      const isWcOrder = sessionId.startsWith("wc_");
      publicApi({
        path: resolvePublicRestUrl("/tickets/orders/send-confirmation"),
        method: "POST",
        data: {
          checkout_session_id: isWcOrder ? "" : sessionId,
          wc_order_id: isWcOrder ? Number(sessionId.replace("wc_", "")) : 0,
          event_id: Number(eventId) || 0,
          instance_ts: Number(instanceTs) || 0,
        },
      }).catch(() => {
        if (!cancelled) {
          checkoutConfirmationSentRef.current = false;
        }
      });
    };

    // Small delay so the backend polling has time to find the completed order.
    const timer = setTimeout(sendConfirmation, 2000);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [checkoutSuccessValue, eventId, instanceTs]);

  useEffect(() => {
    if (!isDialogOpen) {
      return;
    }

    if (dialogStep === "checkout") {
      requestAnimationFrame(() => {
        if (firstNameInputRef.current) {
          firstNameInputRef.current.focus();
        }
      });
      return;
    }

    requestAnimationFrame(() => {
      if (stepOneCheckoutButtonRef.current) {
        stepOneCheckoutButtonRef.current.focus();
      }
    });
  }, [isDialogOpen, dialogStep]);

  const eventTitle = decodeEntities(data?.event_title || "");
  const eventInstanceTitle = decodeEntities(
    data?.event_instance_title ||
      data?.instance_title ||
      window.eventkoi_params?.event?.instance_title ||
      "",
  );
  const eventMeta = data?.event || window.eventkoi_params?.event || {};
  const footerEventTitle = decodeEntities(eventMeta?.title || eventTitle || "");
  const checkoutEventTitle = footerEventTitle || eventTitle || eventInstanceTitle;
  const checkoutEventInstanceTitle = eventInstanceTitle || checkoutEventTitle;
  const footerEventLocation = formatEventLocationLine(eventMeta);
  const renderedEventDate = eventMeta?.is_package
    ? ""
    : getRenderedEventDatetimeText(mountEl, instanceTs, eventMeta);
  const footerEventDate =
    renderedEventDate ||
    formatEventDateLine(
      eventMeta,
      instanceTs || Number(eventMeta?.active_instance?.instance_ts) || 0,
    );

  const selectedTicketItems = useMemo(
    () =>
      displayTickets
        .map((ticket) => {
          const qty = Math.max(0, Number(quantities[String(ticket.id)] || 0));
          if (qty < 1) return null;
          const price = Number(ticket.price) || 0;
          return {
            ticket_id: Number(ticket.id),
            name: String(ticket.name || ""),
            description: String(ticket.description || ""),
            quantity: qty,
            unit_price: price,
            line_total: qty * price,
          };
        })
        .filter(Boolean),
    [displayTickets, quantities],
  );

  const attendeeMode = ["optional", "required"].includes(
    data?.tickets_attendee_details,
  )
    ? data.tickets_attendee_details
    : "off";
  const collectAttendees = attendeeMode !== "off";
  const attendeeEmailRequired =
    collectAttendees && !!data?.tickets_attendee_email_required;

  // One card per seat: "[ticket] - Ticket 2 of 3".
  const attendeeSeats = useMemo(() => {
    if (!collectAttendees) return [];
    const seats = [];
    selectedTicketItems.forEach((item) => {
      for (let seat = 1; seat <= item.quantity; seat += 1) {
        seats.push({
          key: `${item.ticket_id}:${seat}`,
          ticket_id: item.ticket_id,
          ticket_name: item.name,
          seat,
          count: item.quantity,
        });
      }
    });
    return seats;
  }, [collectAttendees, selectedTicketItems]);

  const buyerFullName = [billing.first_name, billing.last_name]
    .map((part) => String(part || "").trim())
    .filter(Boolean)
    .join(" ");

  const getSeatAttendee = (seat, index) => {
    if (index === 0 && firstTicketIsBuyer) {
      return { name: buyerFullName, email: String(billing.email || "").trim() };
    }
    const entry = attendees[seat.key] || {};
    return {
      name: String(entry.name || "").trim(),
      email: String(entry.email || "").trim(),
    };
  };

  const attendeeEntries = attendeeSeats.map((seat, index) => ({
    ...seat,
    ...getSeatAttendee(seat, index),
  }));
  const isValidEmail = (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
  const missingAttendeeNames =
    attendeeMode === "required" &&
    attendeeEntries.some((entry) => entry.name === "");
  const invalidAttendeeEmails = attendeeEntries.some(
    (entry) => entry.email !== "" && !isValidEmail(entry.email),
  );
  const missingAttendeeEmails =
    emailEachAttendee && attendeeEntries.some((entry) => entry.email === "");
  const missingRequiredAttendeeEmails =
    attendeeEmailRequired && attendeeEntries.some((entry) => entry.email === "");
  const hasValidAttendees =
    !collectAttendees ||
    (!missingAttendeeNames &&
      !invalidAttendeeEmails &&
      !missingAttendeeEmails &&
      !missingRequiredAttendeeEmails);

  const summaryDate =
    renderedEventDate ||
    formatEventDateLine(eventMeta, instanceTs) ||
    "";

  const checkoutNote = useMemo(() => {
    const parts = [];
    if (renderedEventDate) {
      parts.push(renderedEventDate);
    } else if (summaryDate) {
      parts.push(summaryDate);
    }
    if (footerEventLocation) {
      parts.push(footerEventLocation);
    }
    return parts.join(" • ");
  }, [renderedEventDate, summaryDate, footerEventLocation]);

  if (!eventId) {
    return null;
  }

  if (loading) {
    return null;
  }

  if (error) {
    const normalized = String(error).toLowerCase();
    if (normalized.includes("invalid event")) {
      return null;
    }
    return (
      <div className="eventkoi-tickets__error text-sm text-destructive">
        {error}
      </div>
    );
  }

  if (!data || data.attendance_mode !== "tickets") {
    return null;
  }

  if (data.event_ended) {
    return (
      <div className="eventkoi-tickets__ended text-sm text-muted-foreground">
        {__(
          "This event has ended and is no longer accepting ticket purchases.",
          "eventkoi-lite",
        )}
      </div>
    );
  }

  if (tickets.length === 0) {
    return null;
  }

  if (displayTickets.length === 0) {
    return null;
  }

  // Ended ticket types can still be listed, but no longer say what is on offer.
  const offeredTickets = displayTickets.filter(
    (ticket) => !getTicketLimits(ticket).saleEnded,
  );

  const prices = (offeredTickets.length ? offeredTickets : displayTickets)
    .map((ticket) => Number(ticket.price))
    .filter((price) => Number.isFinite(price) && price >= 0);

  if (prices.length === 0) {
    return null;
  }

  const minPrice = Math.min(...prices);
  const maxPrice = Math.max(...prices);
  const currency = displayTickets[0]?.currency || tickets[0]?.currency || "USD";

  const formatTicketCurrency = (amount) => {
    const normalizedAmount = Number(amount) || 0;
    const hasCents = Math.abs(normalizedAmount % 1) > 0.000001;

    try {
      return new Intl.NumberFormat(undefined, {
        style: "currency",
        currency,
        currencyDisplay: "symbol",
        minimumFractionDigits: hasCents ? 2 : 0,
        maximumFractionDigits: hasCents ? 2 : 0,
      }).format(normalizedAmount);
    } catch (e) {
      return formatPrice(normalizedAmount, currency);
    }
  };

  const priceRange =
    minPrice === maxPrice
      ? minPrice === 0
        ? __("Free", "eventkoi-lite")
        : formatTicketCurrency(minPrice)
      : `${formatTicketCurrency(minPrice)}-${formatTicketCurrency(
          maxPrice,
        ).replace(/^[^0-9]+/, "")}`;

  const latestSaleEndTs = displayTickets.reduce((latest, ticket) => {
    if (!ticket?.sale_end) return latest;
    const normalized = String(ticket.sale_end).replace(" ", "T") + "Z";
    const parsed = Date.parse(normalized);
    if (!Number.isFinite(parsed)) return latest;
    if (latest === null || parsed > latest) return parsed;
    return latest;
  }, null);

  // A shared sales window only makes sense when every ticket shares that
  // bound. If any ticket is open-ended, sales never collectively start/end,
  // so the aggregate "starts/ends on" line is suppressed.
  const allHaveSaleStart =
    displayTickets.length > 0 &&
    displayTickets.every((ticket) => Boolean(ticket?.sale_start));

  const allHaveSaleEnd =
    displayTickets.length > 0 &&
    displayTickets.every((ticket) => Boolean(ticket?.sale_end));

  const saleEndLabel =
    allHaveSaleEnd && latestSaleEndTs !== null
      ? formatTicketSaleDateTime(latestSaleEndTs)
      : null;

  const allDisplayedUnavailable =
    displayTickets.length > 0 &&
    displayTickets.every((ticket) => getTicketLimits(ticket).unavailable);

  const allDisplayedSoldOut =
    displayTickets.length > 0 &&
    displayTickets.every((ticket) => getTicketLimits(ticket).soldOut);

  const allDisplayedNotStarted =
    displayTickets.length > 0 &&
    displayTickets.every((ticket) => getTicketLimits(ticket).saleNotStarted);

  const allDisplayedSaleEnded =
    displayTickets.length > 0 &&
    displayTickets.every((ticket) => getTicketLimits(ticket).saleEnded);

  const earliestSaleStartTs = displayTickets.reduce((earliest, ticket) => {
    if (!ticket?.sale_start) return earliest;
    const normalized = String(ticket.sale_start).replace(" ", "T") + "Z";
    const parsed = Date.parse(normalized);
    if (!Number.isFinite(parsed)) return earliest;
    if (earliest === null || parsed < earliest) return parsed;
    return earliest;
  }, null);

  const saleStartLabel =
    allHaveSaleStart && earliestSaleStartTs !== null
      ? formatTicketSaleDateTime(earliestSaleStartTs)
      : null;

  const orderTotal = displayTickets.reduce((sum, ticket) => {
    const qty = Math.max(0, Number(quantities[String(ticket.id)] || 0));
    return sum + (Number(ticket.price) || 0) * qty;
  }, 0);
  const canCheckout = selectedTicketItems.length > 0;

  // Per-event total capacity (venue cap). null = unlimited. Caps the combined
  // quantity across all ticket types; the server enforces the same limit.
  const eventTicketsRemaining =
    data?.tickets_event_remaining === null ||
    data?.tickets_event_remaining === undefined
      ? null
      : Math.max(0, Number(data.tickets_event_remaining) || 0);
  const totalSelectedQty = displayTickets.reduce(
    (sum, ticket) =>
      sum + Math.max(0, Number(quantities[String(ticket.id)] || 0)),
    0,
  );
  const eventCapReached =
    eventTicketsRemaining !== null && totalSelectedQty >= eventTicketsRemaining;

  // Remaining tickets shown on the event page box: the number a buyer can
  // actually still purchase. Uses the event capacity remaining and the sum
  // of per-ticket remaining counts; unlimited (null) when either source is
  // unlimited and the other is absent.
  const eventPageRemaining = (() => {
    if (!showRemainingTickets || !offeredTickets.length) return null;
    const candidates = [];
    if (eventTicketsRemaining !== null) candidates.push(eventTicketsRemaining);
    let perTicketSum = 0;
    let allFinite = true;
    for (const ticket of offeredTickets) {
      const raw = ticket?.remaining;
      if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) {
        allFinite = false;
        break;
      }
      perTicketSum += Math.max(0, Number(raw));
    }
    if (allFinite) candidates.push(perTicketSum);
    return candidates.length ? Math.min(...candidates) : null;
  })();

  const clampToEventCap = (ticketId, nextValue, prev) => {
    if (eventTicketsRemaining === null) return nextValue;
    const otherTotal = displayTickets.reduce(
      (sum, t) =>
        String(t.id) === String(ticketId)
          ? sum
          : sum + Math.max(0, Number(prev[String(t.id)] || 0)),
      0,
    );
    return Math.min(nextValue, Math.max(0, eventTicketsRemaining - otherTotal));
  };

  const saleEndByTicket = (saleEnd) => {
    return formatTicketSaleDateTime(saleEnd);
  };

  const saleStartByTicket = (saleStart) => {
    return formatTicketSaleDateTime(saleStart);
  };

  const decrementQty = (ticket) => {
    const { unavailable } = getTicketLimits(ticket);
    if (unavailable) return;
    const id = String(ticket.id);
    setQuantities((prev) => {
      const current = Number.isFinite(Number(prev[id])) ? Number(prev[id]) : 0;
      const nextValue = Math.max(0, current - 1);
      return { ...prev, [id]: nextValue };
    });
  };

  const setQtyFromInput = (ticket, rawValue) => {
    const { maxPerOrderCount, remainingCount, unavailable } =
      getTicketLimits(ticket);
    if (unavailable) return;
    const id = String(ticket.id);
    const parsed = Number.parseInt(String(rawValue), 10);
    const safeValue = Number.isFinite(parsed) ? parsed : 0;

    let nextValue = Math.max(0, safeValue);
    if (maxPerOrderCount && nextValue > maxPerOrderCount) {
      nextValue = maxPerOrderCount;
    }
    if (
      remainingCount !== null &&
      Number.isFinite(remainingCount) &&
      nextValue > remainingCount
    ) {
      nextValue = remainingCount;
    }

    setQuantities((prev) => ({
      ...prev,
      [id]: clampToEventCap(id, nextValue, prev),
    }));
  };

  const incrementQty = (ticket) => {
    const { maxPerOrderCount, remainingCount, unavailable } =
      getTicketLimits(ticket);
    if (unavailable) return;
    const id = String(ticket.id);
    setQuantities((prev) => {
      const current = Number.isFinite(Number(prev[id])) ? Number(prev[id]) : 0;
      let nextValue = current + 1;
      if (maxPerOrderCount && nextValue > maxPerOrderCount) {
        nextValue = maxPerOrderCount;
      }
      if (
        remainingCount !== null &&
        Number.isFinite(remainingCount) &&
        nextValue > remainingCount
      ) {
        nextValue = remainingCount;
      }
      return { ...prev, [id]: Math.max(0, clampToEventCap(id, nextValue, prev)) };
    });
  };

  const canContinueCheckout = selectedTicketItems.length > 0;
  const firstNameValue = String(billing.first_name || "").trim();
  const lastNameValue = String(billing.last_name || "").trim();
  const emailValue = String(billing.email || "").trim();
  const hasValidBillingEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailValue);
  const isFirstNameInvalid = checkoutAttempted && firstNameValue === "";
  const isLastNameInvalid = checkoutAttempted && lastNameValue === "";
  const isEmailInvalid =
    (checkoutAttempted || (emailTouched && emailValue !== "")) &&
    !hasValidBillingEmail;
  const hasRequiredCheckoutFields = checkoutCustomFields.every(
    (field) =>
      !field.required ||
      String(checkoutFieldValues[field.key] || "").trim() !== ""
  );

  // Bring the first field that still needs attention into view.
  const showFirstProblem = () => {
    window.requestAnimationFrame(() => {
      const problem = checkoutFormRef.current?.querySelector(
        '[aria-invalid="true"]'
      );
      const target = problem?.matches("fieldset")
        ? problem.querySelector("input")
        : problem;

      target?.focus({ preventScroll: true });
      problem?.scrollIntoView({ block: "center" });
    });
  };

  const startHostedCheckout = async () => {
    if (!canContinueCheckout || isCheckoutLoading) return;
    setCheckoutAttempted(true);
    showFirstProblem();

    const email = emailValue;
    if (firstNameValue === "" || lastNameValue === "" || email === "") {
      setCheckoutError(__("Please complete all required fields.", "eventkoi-lite"));
      return;
    }
    if (!hasValidBillingEmail) {
      setCheckoutError(__("Please enter a valid email address.", "eventkoi-lite"));
      return;
    }
    if (!hasRequiredCheckoutFields) {
      setCheckoutError(__("Please complete all required fields.", "eventkoi-lite"));
      return;
    }
    if (missingAttendeeNames) {
      setCheckoutError(__("Please enter a name for each ticket.", "eventkoi-lite"));
      return;
    }
    if (missingRequiredAttendeeEmails) {
      setCheckoutError(
        __("Please enter an email address for each ticket.", "eventkoi-lite"),
      );
      return;
    }
    if (invalidAttendeeEmails) {
      setCheckoutError(
        __("Please enter a valid email address for each attendee.", "eventkoi-lite")
      );
      return;
    }
    if (missingAttendeeEmails) {
      setCheckoutError(
        __(
          "Add an email address for each attendee to send them their own ticket.",
          "eventkoi-lite"
        )
      );
      return;
    }
    if (eventTermsRequired && !termsAccepted) {
      setCheckoutError("");
      return;
    }
    if (!allRequiredAgreementsAccepted) {
      setCheckoutError("");
      return;
    }

    const returnUrl = new URL(window.location.href);
    returnUrl.searchParams.set("ek_checkout", "success");
    const checkoutAttemptId =
      typeof window !== "undefined" &&
      window.crypto &&
      typeof window.crypto.randomUUID === "function"
        ? window.crypto.randomUUID()
        : `ek-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

    try {
      setCheckoutError("");
      setIsCheckoutLoading(true);

      // Final client-side inventory re-check before creating checkout session.
      const params = new URLSearchParams();
      if (instanceTs) {
        params.set("instance_ts", String(instanceTs));
      }
      const previousHold = readHold(eventId);
      if (previousHold) params.set("previous_hold", previousHold);
      const latest = await publicApi({
        path: resolvePublicRestUrl(
          `/events/${eventId}/tickets/public?${params.toString()}`,
        ),
      });

      const latestTickets = Array.isArray(latest?.tickets)
        ? latest.tickets
        : [];
      const latestById = new Map(
        latestTickets.map((ticket) => [Number(ticket.id), ticket]),
      );

      for (const selectedItem of selectedTicketItems) {
        const latestTicket = latestById.get(Number(selectedItem.ticket_id));
        if (!latestTicket) {
          throw new Error(
            __(
              "One or more selected tickets are no longer available.",
              "eventkoi-lite",
            ),
          );
        }

        const limits = getTicketLimits(latestTicket);
        if (limits.unavailable) {
          throw new Error(
            sprintf(
              __("“%s” is no longer available.", "eventkoi-lite"),
              latestTicket.name || __("Selected ticket", "eventkoi-lite"),
            ),
          );
        }

        if (
          limits.remainingCount !== null &&
          Number(selectedItem.quantity) > Number(limits.remainingCount)
        ) {
          throw new Error(
            sprintf(
              _n("Only %d left for “%s”.", "Only %d left for “%s”.", Number(limits.remainingCount), "eventkoi-lite"),
              Number(limits.remainingCount),
              latestTicket.name || __("Selected ticket", "eventkoi-lite"),
            ),
          );
        }
      }

      // Keep UI in sync with latest availability after re-check.
      setData(latest);

      const payload = await publicApi({
        path: resolvePublicRestUrl("/tickets/checkout-session"),
        method: "POST",
        data: {
          event_id: Number(eventId) || 0,
          instance_ts: Number(instanceTs) || 0,
          event_instance_ts: Number(instanceTs) || 0,
          event_title: checkoutEventTitle,
          event_instance_title: checkoutEventInstanceTitle,
          checkout_attempt_id: checkoutAttemptId,
          previous_hold: previousHold,
          return_url: returnUrl.toString(),
          checkout_note: checkoutNote,
          wp_user_id: Number(window.eventkoi_params?.rsvp_user?.id) || 0,
          wp_user_label:
            String(
              window.eventkoi_params?.rsvp_user?.username ||
                window.eventkoi_params?.rsvp_user?.user_login ||
                window.eventkoi_params?.rsvp_user?.name ||
                ""
            ).trim() || "",
          first_name: String(billing.first_name || "").trim(),
          last_name: String(billing.last_name || "").trim(),
          email,
          fields: checkoutFieldValues,
          ...(collectAttendees
            ? {
                attendees: attendeeEntries.map((entry) => ({
                  ticket_id: entry.ticket_id,
                  name: entry.name,
                  email: entry.email,
                })),
                email_attendees: emailEachAttendee ? "1" : "",
              }
            : {}),
          terms_accepted: termsAccepted ? "1" : "",
          agreements_accepted: eventAgreements
            .filter((item) => !!agreementsAccepted[item.id])
            .map((item) => item.id),
          items: selectedTicketItems.map((item) => ({
            ticket_id: item.ticket_id,
            name: String(item.name || ""),
            description: String(item.description || ""),
            quantity: item.quantity,
            unit_amount: Math.round((Number(item.unit_price) || 0) * 100),
          })),
        },
      });

      const hostedUrl =
        payload?.hosted_url || payload?.checkout_url || payload?.url;
      if (!hostedUrl) {
        throw new Error(getCheckoutErrorMessage());
      }
      if (payload?.free_order) {
        try {
          const freeUrl = new URL(hostedUrl, window.location.href);
          freeUrl.searchParams.set("ek_free", "1");
          window.location.href = freeUrl.toString();
          return;
        } catch (e) {
          // Fall through to the plain return URL.
        }
      }
      saveHold(eventId, payload?.hold_id);
      window.location.href = hostedUrl;
    } catch (err) {
      setCheckoutError(getCheckoutErrorMessage(err));
      setIsCheckoutLoading(false);
      window.requestAnimationFrame(() => {
        document
          .getElementById(checkoutErrorId)
          ?.scrollIntoView({ block: "nearest" });
      });
    }
  };

  return (
    <div className="eventkoi-tickets__widget w-full rounded-[10px] border p-6" style={{ backgroundColor: '#f3f3f3', borderColor: '#dcdcdc' }}>
      <div className="flex flex-col gap-6">
        {checkoutSuccessValue && checkoutSuccessValue !== "pending" ? (
          <div
            ref={checkoutNoticeRef}
            tabIndex={-1}
            role="status"
            className="eventkoi-tickets__checkout-notice rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 outline-none"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="flex min-w-0 items-start gap-2">
                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                <div className="min-w-0">
                  <div className="text-sm font-medium text-emerald-900">
                    {checkoutWasFree
                      ? __("You're booked", "eventkoi-lite")
                      : __("Payment successful", "eventkoi-lite")}
                  </div>
                  <div className="mt-0.5 text-xs text-emerald-800">
                    {__(
                      "Your order is confirmed and your tickets will be sent by email.",
                      "eventkoi-lite",
                    )}
                  </div>
                </div>
              </div>
              <button
                type="button"
                className="inline-flex h-6 w-6 items-center justify-center rounded-md text-emerald-700 hover:bg-emerald-100"
                onClick={() => {
                  setCheckoutSuccessSessionId("");
                  clearCheckoutSuccessFromUrl();
                }}
                aria-label={__("Dismiss success message", "eventkoi-lite")}
              >
                <X className="size-4" />
              </button>
            </div>
          </div>
        ) : null}
        {checkoutSuccessValue === "pending" ? (
          <div
            ref={checkoutNoticeRef}
            tabIndex={-1}
            role="status"
            className="eventkoi-tickets__checkout-notice rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 outline-none"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="flex min-w-0 items-start gap-2">
                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-amber-600" />
                <div className="min-w-0">
                  <div className="text-sm font-medium text-amber-900">
                    {__("Order received", "eventkoi-lite")}
                  </div>
                  <div className="mt-0.5 text-xs text-amber-800">
                    {__(
                      "Your tickets will be sent by email once payment is confirmed.",
                      "eventkoi-lite",
                    )}
                  </div>
                </div>
              </div>
              <button
                type="button"
                className="inline-flex h-6 w-6 items-center justify-center rounded-md text-amber-700 hover:bg-amber-100"
                onClick={() => {
                  setCheckoutSuccessSessionId("");
                  clearCheckoutSuccessFromUrl();
                }}
                aria-label={__("Dismiss message", "eventkoi-lite")}
              >
                <X className="size-4" />
              </button>
            </div>
          </div>
        ) : null}

        <div className="flex items-center justify-between gap-4">
          <div className="text-base font-semibold uppercase tracking-normal text-foreground">
            {__("Tickets", "eventkoi-lite")}
          </div>
          <div className="text-3xl font-semibold leading-none text-foreground tabular-nums">
            {priceRange}
          </div>
        </div>

        {allDisplayedSaleEnded && saleEndLabel ? (
          <div className="eventkoi-tickets__sale-window text-base text-muted-foreground">
            {sprintf(__("Ticket sales ended on %s.", "eventkoi-lite"), saleEndLabel)}
          </div>
        ) : saleStartLabel && saleEndLabel ? (
          <div className="eventkoi-tickets__sale-window text-base text-muted-foreground">
            {sprintf(
              __("Ticket sales start on %1$s and end on %2$s.", "eventkoi-lite"),
              saleStartLabel,
              saleEndLabel,
            )}
          </div>
        ) : saleEndLabel ? (
          <div className="eventkoi-tickets__sale-window text-base text-muted-foreground">
            {sprintf(__("Ticket sales end on %s.", "eventkoi-lite"), saleEndLabel)}
          </div>
        ) : null}

        {eventPageRemaining !== null && eventPageRemaining > 0 ? (
          <div className="text-base text-muted-foreground">
            {sprintf(
              /* translators: %s: number of tickets still available. */
              _n(
                "%s ticket left",
                "%s tickets left",
                eventPageRemaining,
                "eventkoi-lite",
              ),
              new Intl.NumberFormat().format(eventPageRemaining),
            )}
          </div>
        ) : null}

        <Button
          type="button"
          className="h-14 w-full text-base font-semibold"
          onClick={() => {
            if (!allDisplayedSoldOut) {
              setIsDialogOpen(true);
            }
          }}
          disabled={allDisplayedSoldOut}
        >
          <Ticket className="me-2 size-5" aria-hidden="true" />
          {allDisplayedSoldOut
            ? __("Sold out", "eventkoi-lite")
            : allDisplayedUnavailable &&
                !allDisplayedNotStarted &&
                !allDisplayedSaleEnded
              ? __("Not on sale", "eventkoi-lite")
              : __("Get tickets", "eventkoi-lite")}
        </Button>

        <Dialog open={isDialogOpen} onOpenChange={setIsDialogOpen}>
          <DialogContent
            className={`eventkoi-front ${dialogSheetClass} sm:max-w-[900px] focus:outline-none`}
            // Do not jump to the first quantity button (on a phone that
            // scrolls the sheet), but do move focus into the dialog. Left on
            // the page behind, Tab walked the page under the overlay and
            // Escape could not hand focus back to the Get tickets button.
            onOpenAutoFocus={(event) => {
              event.preventDefault();
              const active = document.activeElement;
              dialogReturnFocusRef.current =
                active instanceof HTMLElement && active !== document.body
                  ? active
                  : null;
              event.currentTarget.focus({ preventScroll: true });
            }}
            // The dialog is opened from a plain button (and from #buy-tickets
            // links), not a Radix trigger, so Radix has nothing to return
            // focus to on its own.
            onCloseAutoFocus={(event) => {
              const opener = dialogReturnFocusRef.current;
              if (opener && document.contains(opener)) {
                event.preventDefault();
                opener.focus({ preventScroll: true });
              }
            }}
          >
            <DialogHeader className="sr-only">
              <DialogTitle>{__("Ticket checkout", "eventkoi-lite")}</DialogTitle>
              <DialogDescription>
                {__(
                  "Select tickets and complete billing information to continue to payment.",
                  "eventkoi-lite",
                )}
              </DialogDescription>
            </DialogHeader>
            {dialogStep === "tickets" ? (
              <>
                <div className="flex-none p-5 pb-4 pe-12 sm:p-6 sm:pb-4 sm:pe-12">
                  <div className="text-2xl font-semibold leading-none text-foreground">
                    {__("Buy tickets", "eventkoi-lite")}
                  </div>
                </div>

                <DialogBody>
                <div className="px-5 sm:px-6">
                  {displayTickets.map((ticket, idx) => {
                    const qty = Math.max(
                      0,
                      Number(quantities[String(ticket.id)] || 0),
                    );
                    const ticketSaleEnd = saleEndByTicket(ticket.sale_end);
                    const ticketSaleStart = saleStartByTicket(ticket.sale_start);
                    const {
                      remainingCount,
                      maxPerOrderCount,
                      maxAllowedQty,
                      saleNotStarted,
                      saleEnded,
                      unavailable,
                      unavailableLabel,
                    } = getTicketLimits(ticket);
                    const liveTicketsLeft = remainingCount;
                    return (
                      <div key={ticket.id} data-ek-ticket-id={ticket.id}>
                        {idx > 0 ? (
                          <div className="h-px w-full bg-border" />
                        ) : null}
                        <div
                          className={`grid grid-cols-1 gap-4 py-6 sm:grid-cols-[1fr_auto] sm:gap-6 ${
                            idx === 0 ? "pt-0" : ""
                          }`}
                        >
                          <div>
                            <div className="flex items-start gap-3">
                              <Ticket className="size-5 shrink-0 text-foreground" aria-hidden="true" />
                              <div className="min-w-0">
                                <div className="text-[20px] font-semibold leading-none text-foreground tabular-nums">
                                  {(Number(ticket.price) || 0) === 0
                                    ? __("Free", "eventkoi-lite")
                                    : formatTicketCurrency(Number(ticket.price) || 0)}
                                </div>
                                <div className="mt-1 text-sm font-medium leading-tight text-foreground">
                                  {ticket.name}
                                </div>
                                {ticket.description ? (
                                  <div className="text-sm leading-relaxed text-muted-foreground">
                                    {ticket.description}
                                  </div>
                                ) : null}
                                {String(ticket.terms_conditions || "").trim() ? (
                                  <div
                                    className="eventkoi-ticket-terms mt-1 text-xs leading-relaxed text-muted-foreground"
                                    dangerouslySetInnerHTML={{
                                      __html: ticket.terms_conditions,
                                    }}
                                  />
                                ) : null}
                                {saleNotStarted && ticketSaleStart && ticketSaleEnd ? (
                                  <div className="mt-2 text-xs font-semibold text-muted-foreground">
                                    {sprintf(
                                      __(
                                        "Ticket sales start on %1$s and end on %2$s.",
                                        "eventkoi-lite",
                                      ),
                                      ticketSaleStart,
                                      ticketSaleEnd,
                                    )}
                                  </div>
                                ) : saleNotStarted && ticketSaleStart ? (
                                  <div className="mt-2 text-xs font-semibold text-muted-foreground">
                                    {sprintf(
                                      __("Ticket sales start on %s.", "eventkoi-lite"),
                                      ticketSaleStart,
                                    )}
                                  </div>
                                ) : saleEnded && ticketSaleEnd ? (
                                  <div className="mt-2 text-xs font-semibold text-muted-foreground">
                                    {sprintf(
                                      __(
                                        "Ticket sales ended on %s.",
                                        "eventkoi-lite",
                                      ),
                                      ticketSaleEnd,
                                    )}
                                  </div>
                                ) : ticketSaleStart && ticketSaleEnd ? (
                                  <div className="mt-2 text-xs font-semibold text-muted-foreground">
                                    {sprintf(
                                      __(
                                        "Ticket sales started on %1$s and end on %2$s.",
                                        "eventkoi-lite",
                                      ),
                                      ticketSaleStart,
                                      ticketSaleEnd,
                                    )}
                                  </div>
                                ) : ticketSaleEnd ? (
                                  <div className="text-sm text-muted-foreground">
                                    {sprintf(
                                      __(
                                        "Ticket sales ends on %s.",
                                        "eventkoi-lite",
                                      ),
                                      ticketSaleEnd,
                                    )}
                                  </div>
                                ) : null}
                              </div>
                            </div>
                          </div>

                          <div className="flex min-w-0 flex-col items-start justify-center sm:min-w-[180px] sm:items-end">
                            <div className="flex flex-col items-center">
                              <div className="flex items-center gap-2">
                                <button
                                  type="button"
                                  className="focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 inline-flex h-8 w-8 items-center justify-center rounded-sm border border-input bg-background text-foreground disabled:opacity-50"
                                  onClick={() => decrementQty(ticket)}
                                  disabled={unavailable || qty <= 0}
                                  aria-label={sprintf(
                                    __("Decrease quantity for %s", "eventkoi-lite"),
                                    ticket.name || __("ticket", "eventkoi-lite"),
                                  )}
                                >
                                  <Minus className="size-3.5" />
                                </button>
                                <input
                                  type="number"
                                  inputMode="numeric"
                                  min={0}
                                  max={maxAllowedQty ?? undefined}
                                  value={qty}
                                  onChange={(e) =>
                                    setQtyFromInput(ticket, e.target.value)
                                  }
                                  className="focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 h-8 w-[44px] rounded-sm border border-input bg-background px-1 text-center text-base sm:text-sm font-medium tabular-nums text-foreground [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none disabled:opacity-50"
                                  aria-label={sprintf(
                                    __("Quantity for %s", "eventkoi-lite"),
                                    ticket.name || __("ticket", "eventkoi-lite"),
                                  )}
                                  disabled={unavailable}
                                />
                                <button
                                  type="button"
                                  className="focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 inline-flex h-8 w-8 items-center justify-center rounded-sm border border-foreground bg-foreground text-background disabled:opacity-50"
                                  onClick={() => incrementQty(ticket)}
                                  disabled={
                                    unavailable ||
                                    (maxPerOrderCount &&
                                      qty >= maxPerOrderCount) ||
                                    (remainingCount !== null &&
                                      qty >= remainingCount)
                                  }
                                  aria-label={sprintf(
                                    __("Increase quantity for %s", "eventkoi-lite"),
                                    ticket.name || __("ticket", "eventkoi-lite"),
                                  )}
                                >
                                  <Plus className="size-3.5" />
                                </button>
                              </div>
                              {unavailable ? (
                                <div className="mt-2 text-center text-xs text-muted-foreground">
                                  {unavailableLabel}
                                </div>
                              ) : showRemainingTickets &&
                                liveTicketsLeft !== null ? (
                                <div className="mt-2 text-center text-xs text-muted-foreground">
                                  {sprintf(
                                    _n("%d ticket left.", "%d tickets left.", liveTicketsLeft, "eventkoi-lite"),
                                    liveTicketsLeft,
                                  )}
                                </div>
                              ) : null}
                            </div>
                          </div>
                        </div>
                      </div>
                    );
                  })}
                </div>

                {eventTicketsRemaining !== null && showRemainingTickets ? (
                  <div className="px-5 pb-3 text-xs font-medium text-muted-foreground sm:px-6">
                    {eventTicketsRemaining > 0
                      ? sprintf(
                          /* translators: %d: number of tickets left for the whole event. */
                          _n(
                            "%d ticket left for this event",
                            "%d tickets left for this event",
                            eventTicketsRemaining,
                            "eventkoi-lite",
                          ),
                          eventTicketsRemaining,
                        )
                      : __("This event is sold out.", "eventkoi-lite")}
                  </div>
                ) : null}
                </DialogBody>

                <div className="flex-none border-t border-border bg-muted/30 px-5 py-5 sm:px-6 sm:py-6">
                  <div className="flex flex-col gap-4 sm:grid sm:grid-cols-[1fr_auto] sm:items-center">
                    <div className="min-w-0">
                      <div className="text-[18px] font-medium leading-tight text-foreground">
                        {footerEventTitle}
                      </div>
                      {footerEventLocation ? (
                        <div className="mt-1 flex items-start gap-2 text-sm text-foreground">
                          <MapPin className="mt-0.5 size-4 shrink-0" />
                          <span className="min-w-0 [overflow-wrap:anywhere]">{footerEventLocation}</span>
                        </div>
                      ) : null}
                      {footerEventDate ? (
                        <div className="mt-1 flex items-start gap-2 text-sm text-foreground">
                          <Calendar className="mt-0.5 size-4 shrink-0" />
                          <span className="whitespace-pre-line">{footerEventDate}</span>
                        </div>
                      ) : null}
                    </div>

                    <div className="flex flex-col items-stretch justify-center gap-3 sm:items-end">
                      <div className="flex items-center justify-between gap-3 leading-none sm:justify-start">
                        <span className="text-sm leading-none text-muted-foreground">
                          {__("Total", "eventkoi-lite")}
                        </span>
                        <span className="text-3xl leading-none font-semibold tabular-nums text-foreground">
                          <span role="status" aria-live="polite">
                            {formatTicketCurrency(orderTotal)}
                          </span>
                        </span>
                      </div>
                      <div className="flex flex-wrap items-center justify-between gap-3 sm:justify-end sm:gap-5">
                        <button
                          type="button"
                          className="focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 shrink-0 text-sm leading-[20px] text-foreground border-0 border-b border-transparent hover:border-foreground transition-none"
                          onClick={() => {
                            const cleared = {};
                            displayTickets.forEach((ticket) => {
                              cleared[String(ticket.id)] = 0;
                            });
                            setQuantities(cleared);
                          }}
                        >
                          {__("Clear all", "eventkoi-lite")}
                        </button>
                        <button
                          ref={stepOneCheckoutButtonRef}
                          type="button"
                          data-ek-react-checkout="1"
                          className="!block min-w-[118px] rounded-md border border-transparent bg-primary px-4 py-[8px] text-sm font-medium text-primary-foreground text-center transition-none hover:bg-primary/90 hover:text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50"
                          disabled={
                            !canCheckout ||
                            allDisplayedNotStarted ||
                            allDisplayedSaleEnded
                          }
                          onClick={() => {
                            setCheckoutError("");
                            setDialogStep("checkout");
                          }}
                        >
                          {__("Checkout", "eventkoi-lite")}
                        </button>
                      </div>
                      {allDisplayedNotStarted && saleStartLabel ? (
                        <div className="mt-1 text-sm font-medium text-destructive text-end">
                          {sprintf(
                            __("Ticket sales start on %s.", "eventkoi-lite"),
                            saleStartLabel,
                          )}
                        </div>
                      ) : allDisplayedSaleEnded ? (
                        <div className="mt-1 text-sm font-medium text-destructive text-end">
                          {__("Ticket sales have ended.", "eventkoi-lite")}
                        </div>
                      ) : null}
                    </div>
                  </div>
                </div>
              </>
            ) : (
              <form
                ref={checkoutFormRef}
                className="flex min-h-0 flex-1 flex-col overflow-hidden"
                onSubmit={(event) => {
                  event.preventDefault();
                  startHostedCheckout();
                }}
                noValidate
              >
                <DialogHeader className="sr-only">
                  <DialogTitle>
                    {__("Checkout", "eventkoi-lite")}
                  </DialogTitle>
                  <DialogDescription>
                    {__("Checkout billing step", "eventkoi-lite")}
                  </DialogDescription>
                </DialogHeader>

                <div className="flex-none px-5 pt-6 pb-4 pe-12 sm:px-6 sm:pe-12">
                  <h3
                    id={stepTwoHeadingId}
                    className="text-lg font-medium text-foreground"
                  >
                    {__("Billing information", "eventkoi-lite")}
                  </h3>
                </div>

                <DialogBody className="px-5 pb-6 sm:px-6">
                  <div className="grid min-w-0 gap-8 md:grid-cols-[1fr_320px]">
                    <div className="min-w-0 space-y-4">
                      <div className="grid gap-3 sm:grid-cols-2">
                      <div className="space-y-1.5">
                        <label
                          htmlFor={firstNameId}
                          className="font-medium text-[13px] text-foreground"
                        >
                          {__("First name", "eventkoi-lite")}
                          <span aria-hidden="true" className="text-destructive"> *</span>
                        </label>
                        <input
                          id={firstNameId}
                          ref={firstNameInputRef}
                          type="text"
                          required
                          autoComplete="given-name"
                          aria-invalid={isFirstNameInvalid ? "true" : "false"}
                          aria-describedby={
                            isFirstNameInvalid ? firstNameErrorId : undefined
                          }
                          value={billing.first_name}
                          onChange={(event) =>
                            setBilling((prev) => ({
                              ...prev,
                              first_name: event.target.value,
                            }))
                          }
                          className={`h-10 w-full rounded-md border bg-background px-3 text-base sm:text-sm text-foreground outline-none focus-visible:ring-2 ${
                            isFirstNameInvalid
                              ? "border-destructive focus-visible:ring-destructive"
                              : "border-input focus-visible:ring-ring"
                          }`}
                        />
                        {isFirstNameInvalid ? (
                          <p
                            id={firstNameErrorId}
                            className="text-xs text-destructive"
                          >
                            {__("First name is required.", "eventkoi-lite")}
                          </p>
                        ) : null}
                      </div>
                      <div className="space-y-1.5">
                        <label
                          htmlFor={lastNameId}
                          className="font-medium text-[13px] text-foreground"
                        >
                          {__("Last name", "eventkoi-lite")}
                          <span aria-hidden="true" className="text-destructive"> *</span>
                        </label>
                        <input
                          id={lastNameId}
                          type="text"
                          required
                          autoComplete="family-name"
                          aria-invalid={isLastNameInvalid ? "true" : "false"}
                          aria-describedby={
                            isLastNameInvalid ? lastNameErrorId : undefined
                          }
                          value={billing.last_name}
                          onChange={(event) =>
                            setBilling((prev) => ({
                              ...prev,
                              last_name: event.target.value,
                            }))
                          }
                          className={`h-10 w-full rounded-md border bg-background px-3 text-base sm:text-sm text-foreground outline-none focus-visible:ring-2 ${
                            isLastNameInvalid
                              ? "border-destructive focus-visible:ring-destructive"
                              : "border-input focus-visible:ring-ring"
                          }`}
                        />
                        {isLastNameInvalid ? (
                          <p
                            id={lastNameErrorId}
                            className="text-xs text-destructive"
                          >
                            {__("Last name is required.", "eventkoi-lite")}
                          </p>
                        ) : null}
                      </div>
                    </div>

                    <div className="space-y-1.5">
                      <label
                        htmlFor={emailId}
                        className="font-medium text-[13px] text-foreground"
                      >
                        {__("Email address", "eventkoi-lite")}
                        <span aria-hidden="true" className="text-destructive"> *</span>
                      </label>
                      <input
                        id={emailId}
                        type="email"
                        required
                        autoComplete="email"
                        aria-invalid={isEmailInvalid ? "true" : "false"}
                        aria-describedby={
                          isEmailInvalid
                            ? `${emailHelpId} ${emailErrorId}`
                            : emailHelpId
                        }
                        value={billing.email}
                        onChange={(event) =>
                          setBilling((prev) => ({
                            ...prev,
                            email: event.target.value,
                          }))
                        }
                        onBlur={() => setEmailTouched(true)}
                        className={`h-10 w-full rounded-md border bg-background px-3 text-base sm:text-sm text-foreground outline-none focus-visible:ring-2 ${
                          isEmailInvalid
                            ? "border-destructive focus-visible:ring-destructive"
                            : "border-input focus-visible:ring-ring"
                        }`}
                      />
                      {isEmailInvalid ? (
                        <p
                          id={emailErrorId}
                          className="text-xs text-destructive"
                        >
                          {__(
                            "Please enter a valid email address.",
                            "eventkoi-lite",
                          )}
                        </p>
                      ) : null}
                      <p
                        id={emailHelpId}
                        className="text-xs text-muted-foreground"
                      >
                        {__(
                          "We will send your tickets to this email address.",
                          "eventkoi-lite",
                        )}
                      </p>
                    </div>

                    {collectAttendees && attendeeSeats.length > 0 ? (
                      <div className="space-y-3 pt-2">
                        <div className="space-y-1">
                          <div className="font-medium text-[13px] text-foreground">
                            {__("Attendees", "eventkoi-lite")}
                          </div>
                          <p className="text-xs text-muted-foreground">
                            {attendeeMode === "required" && attendeeEmailRequired
                              ? __(
                                  "Enter the name and email address of the person using each ticket.",
                                  "eventkoi-lite",
                                )
                              : attendeeMode === "required"
                              ? __(
                                  "Enter the name of the person using each ticket.",
                                  "eventkoi-lite",
                                )
                              : attendeeEmailRequired
                              ? __(
                                  "Enter the email address of the person using each ticket.",
                                  "eventkoi-lite",
                                )
                              : __(
                                  "Optional. Tell us who each ticket is for.",
                                  "eventkoi-lite",
                                )}
                          </p>
                        </div>

                        {attendeeSeats.map((seat, index) => {
                          const isBuyerSeat = index === 0 && firstTicketIsBuyer;
                          const entry = getSeatAttendee(seat, index);
                          const nameId = `${idPrefix}-attendee-${seat.key}-name`;
                          const emailId = `${idPrefix}-attendee-${seat.key}-email`;
                          const nameInvalid =
                            checkoutAttempted &&
                            attendeeMode === "required" &&
                            entry.name === "";
                          const emailInvalid =
                            checkoutAttempted &&
                            ((entry.email !== "" && !isValidEmail(entry.email)) ||
                              ((emailEachAttendee || attendeeEmailRequired) &&
                                entry.email === ""));
                          const setSeatValue = (field, value) =>
                            setAttendees((prev) => ({
                              ...prev,
                              [seat.key]: { ...(prev[seat.key] || {}), [field]: value },
                            }));
                          const inputClass = (invalid) =>
                            `h-10 w-full rounded-md border bg-background px-3 text-base sm:text-sm text-foreground outline-none focus-visible:ring-2 disabled:bg-muted/40 disabled:text-muted-foreground ${
                              invalid
                                ? "border-destructive focus-visible:ring-destructive"
                                : "border-input focus-visible:ring-ring"
                            }`;

                          return (
                            <div
                              key={seat.key}
                              className="space-y-3 rounded-md border border-border p-4"
                            >
                              <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="text-[13px] font-medium text-foreground">
                                  {sprintf(
                                    /* translators: 1: ticket name, 2: seat number, 3: seats of this ticket type */
                                    __("%1$s - Ticket %2$d of %3$d", "eventkoi-lite"),
                                    seat.ticket_name,
                                    seat.seat,
                                    seat.count,
                                  )}
                                </div>
                                {index === 0 ? (
                                  <label
                                    htmlFor={`${idPrefix}-attendee-self`}
                                    className="isolate relative before:absolute before:inset-x-0 before:-inset-y-2 before:-z-10 before:content-[''] flex items-center gap-2 text-xs text-muted-foreground cursor-pointer"
                                  >
                                    <input
                                      id={`${idPrefix}-attendee-self`}
                                      type="checkbox"
                                      checked={firstTicketIsBuyer}
                                      onChange={(event) =>
                                        setFirstTicketIsBuyer(event.target.checked)
                                      }
                                      className="size-4 rounded border-input"
                                    />
                                    {__("This ticket is for me", "eventkoi-lite")}
                                  </label>
                                ) : null}
                              </div>
                              <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                  <label
                                    htmlFor={nameId}
                                    className="text-xs font-medium text-foreground"
                                  >
                                    {__("Name", "eventkoi-lite")}
                                    {attendeeMode === "required" ? (
                                      <span aria-hidden="true" className="text-destructive"> *</span>
                                    ) : null}
                                  </label>
                                  <input
                                    id={nameId}
                                    type="text"
                                    autoComplete="off"
                                    value={entry.name}
                                    disabled={isBuyerSeat}
                                    required={attendeeMode === "required"}
                                    aria-invalid={nameInvalid ? "true" : "false"}
                                    onChange={(event) =>
                                      setSeatValue("name", event.target.value)
                                    }
                                    className={inputClass(nameInvalid)}
                                  />
                                  {nameInvalid ? (
                                    <p className="text-xs text-destructive">
                                      {__("Please enter a name for each ticket.", "eventkoi-lite")}
                                    </p>
                                  ) : null}
                                </div>
                                <div className="space-y-1.5">
                                  <label
                                    htmlFor={emailId}
                                    className="text-xs font-medium text-foreground"
                                  >
                                    {__("Email", "eventkoi-lite")}
                                    {attendeeEmailRequired ? (
                                      <span aria-hidden="true" className="text-destructive"> *</span>
                                    ) : null}
                                  </label>
                                  <input
                                    id={emailId}
                                    type="email"
                                    autoComplete="off"
                                    value={entry.email}
                                    disabled={isBuyerSeat}
                                    required={attendeeEmailRequired}
                                    aria-invalid={emailInvalid ? "true" : "false"}
                                    onChange={(event) =>
                                      setSeatValue("email", event.target.value)
                                    }
                                    className={inputClass(emailInvalid)}
                                  />
                                  {emailInvalid ? (
                                    <p className="text-xs text-destructive">
                                      {__("Please enter a valid email address.", "eventkoi-lite")}
                                    </p>
                                  ) : null}
                                </div>
                              </div>
                            </div>
                          );
                        })}

                        <label
                          htmlFor={`${idPrefix}-attendee-emails`}
                          className="isolate relative before:absolute before:inset-x-0 before:-inset-y-2 before:-z-10 before:content-[''] flex items-start gap-2.5 text-xs leading-relaxed text-muted-foreground cursor-pointer"
                        >
                          <input
                            id={`${idPrefix}-attendee-emails`}
                            type="checkbox"
                            checked={emailEachAttendee}
                            onChange={(event) =>
                              setEmailEachAttendee(event.target.checked)
                            }
                            className="mt-0.5 size-4 shrink-0 rounded border-input"
                          />
                          <span>
                            {__(
                              "Email each attendee their own ticket. You still receive all of them.",
                              "eventkoi-lite",
                            )}
                          </span>
                        </label>
                      </div>
                    ) : null}

                    {checkoutCustomFields.map((field) => {
                      const fieldId = `eventkoi-checkout-field-${field.key}`;
                      const value = checkoutFieldValues[field.key] ?? "";
                      const setValue = (next) =>
                        setCheckoutFieldValues((prev) => ({
                          ...prev,
                          [field.key]: next,
                        }));
                      const isFieldInvalid =
                        checkoutAttempted &&
                        field.required &&
                        String(value).trim() === "";
                      const inputClass = `h-10 w-full rounded-md border bg-background px-3 text-base sm:text-sm text-foreground outline-none focus-visible:ring-2 ${
                        isFieldInvalid
                          ? "border-destructive focus-visible:ring-destructive"
                          : "border-input focus-visible:ring-ring"
                      }`;

                      if (field.type === "checkbox") {
                        return (
                          <label
                            key={field.key}
                            htmlFor={fieldId}
                            className="flex items-center gap-2 text-sm font-normal text-foreground cursor-pointer"
                          >
                            <input
                              id={fieldId}
                              type="checkbox"
                              checked={!!value}
                              required={field.required}
                              aria-invalid={isFieldInvalid ? "true" : "false"}
                              onChange={(event) =>
                                setValue(event.target.checked ? "1" : "")
                              }
                              className="size-4 rounded border-input"
                            />
                            {field.label}
                          </label>
                        );
                      }

                      return (
                        <div key={field.key} className="space-y-1.5">
                          <label
                            htmlFor={fieldId}
                            className="font-medium text-[13px] text-foreground"
                          >
                            {field.label}
                          </label>
                          {field.type === "textarea" ? (
                            <textarea
                              id={fieldId}
                              value={value}
                              required={field.required}
                              aria-invalid={isFieldInvalid ? "true" : "false"}
                              placeholder={field.placeholder || undefined}
                              onChange={(event) => setValue(event.target.value)}
                              className={`${inputClass} h-auto min-h-[80px] py-2`}
                            />
                          ) : field.type === "select" ? (
                            <select
                              id={fieldId}
                              value={value}
                              required={field.required}
                              aria-invalid={isFieldInvalid ? "true" : "false"}
                              onChange={(event) => setValue(event.target.value)}
                              className={inputClass}
                            >
                              <option value="">
                                {field.placeholder ||
                                  __("Select...", "eventkoi-lite")}
                              </option>
                              {(field.options || []).map((option) => (
                                <option key={option} value={option}>
                                  {option}
                                </option>
                              ))}
                            </select>
                          ) : (
                            <input
                              id={fieldId}
                              type={field.type === "text" ? "text" : field.type}
                              value={value}
                              required={field.required}
                              aria-invalid={isFieldInvalid ? "true" : "false"}
                              placeholder={field.placeholder || undefined}
                              onChange={(event) => setValue(event.target.value)}
                              className={inputClass}
                            />
                          )}
                          {isFieldInvalid ? (
                            <p className="text-xs text-destructive">
                              {sprintf(
                                /* translators: %s: field label */
                                __("%s is required.", "eventkoi-lite"),
                                field.label
                              )}
                            </p>
                          ) : null}
                        </div>
                      );
                    })}

                    {checkoutError ? (
                      <div
                        id={checkoutErrorId}
                        role="alert"
                        aria-live="assertive"
                        className="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                      >
                        {checkoutError}
                      </div>
                    ) : null}
                    </div>

                  <div className="min-w-0 rounded-xl border border-border bg-muted/50 px-5 py-6 sm:px-6">
                    <div className="text-lg font-medium text-foreground">
                      {__("Order summary", "eventkoi-lite")}
                    </div>
                    <div className="mt-6 border-b border-border pb-6">
                      <div className="text-sm font-medium leading-tight text-foreground">
                        {footerEventTitle}
                      </div>
                      {footerEventLocation ? (
                        <div className="mt-3 flex items-start gap-2 text-sm text-foreground">
                          <MapPin className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                          <span className="min-w-0 [overflow-wrap:anywhere]">{footerEventLocation}</span>
                        </div>
                      ) : null}
                      {footerEventDate ? (
                        <div className="mt-2.5 flex items-start gap-2 text-sm text-foreground">
                          <Calendar className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                          <span className="whitespace-pre-line">{footerEventDate}</span>
                        </div>
                      ) : null}
                    </div>

                    <div className="py-6 space-y-3">
                      {selectedTicketItems.map((item) => (
                        <div
                          key={item.ticket_id}
                          className="flex items-start justify-between gap-2"
                        >
                          <div className="min-w-0 text-sm leading-tight text-foreground">
                            <div>{`${item.quantity}x ${item.name}`}</div>
                          </div>
                          <div className="shrink-0 text-sm font-medium text-foreground">
                            {formatPrice(item.line_total, currency)}
                          </div>
                        </div>
                      ))}
                    </div>

                    <div className="border-t border-border pt-6">
                      <div className="flex items-center justify-between">
                        <span className="text-base font-medium text-foreground">
                          {__("Total", "eventkoi-lite")}
                        </span>
                        <span className="text-base font-medium tabular-nums text-foreground">
                          <span role="status" aria-live="polite">
                            {formatPrice(orderTotal, currency)}
                          </span>
                        </span>
                      </div>
                    </div>

                    {eventTermsConditions || eventAgreements.length > 0 ? (
                      <div className="mt-6 space-y-2.5 border-t border-border pt-6">
                        {eventTermsConditions ? (
                          <>
                            <div
                              className="eventkoi-ticket-terms min-h-[6rem] max-h-[70vh] resize-y overflow-y-auto rounded-md border border-border bg-muted/20 p-3 text-xs leading-relaxed text-muted-foreground [&_a]:underline"
                              style={{ height: "12rem" }}
                              dangerouslySetInnerHTML={{
                                __html: eventTermsConditions,
                              }}
                            />
                            {eventTermsRequired ? (
                              <div className="space-y-1.5">
                              <label
                                htmlFor={`${idPrefix}-terms-accept`}
                                className="isolate relative before:absolute before:inset-x-0 before:-inset-y-2 before:-z-10 before:content-[''] flex items-start gap-2.5 text-xs leading-relaxed text-muted-foreground"
                              >
                                <input
                                  id={`${idPrefix}-terms-accept`}
                                  type="checkbox"
                                  checked={termsAccepted}
                                  aria-invalid={checkoutAttempted && !termsAccepted ? "true" : "false"}
                                  onChange={(event) => {
                                    setTermsAccepted(event.target.checked);
                                    if (event.target.checked) setCheckoutError("");
                                  }}
                                  className="mt-0.5 size-4 shrink-0 rounded border-input"
                                />
                                <span>
                                  {__(
                                    "I have read and agree to the terms & conditions.",
                                    "eventkoi-lite"
                                  )}
                                </span>
                              </label>
                              {checkoutAttempted && !termsAccepted ? (
                                <p role="alert" className="m-0 text-xs text-destructive">
                                  {__("Please agree to the terms & conditions to continue.", "eventkoi-lite")}
                                </p>
                              ) : null}
                              </div>
                            ) : null}
                          </>
                        ) : null}
                        {eventAgreements.map((agreement) => (
                          <label
                            key={agreement.id}
                            htmlFor={`${idPrefix}-agreement-${agreement.id}`}
                            className="isolate relative before:absolute before:inset-x-0 before:-inset-y-2 before:-z-10 before:content-[''] flex items-start gap-2.5 text-xs leading-relaxed text-muted-foreground"
                          >
                            <input
                              id={`${idPrefix}-agreement-${agreement.id}`}
                              type="checkbox"
                              checked={!!agreementsAccepted[agreement.id]}
                              aria-invalid={
                                checkoutAttempted &&
                                agreement.required !== false &&
                                !agreementsAccepted[agreement.id]
                                  ? "true"
                                  : "false"
                              }
                              onChange={(event) => {
                                setAgreementsAccepted((prev) => ({
                                  ...prev,
                                  [agreement.id]: event.target.checked,
                                }));
                                if (event.target.checked) setCheckoutError("");
                              }}
                              className="mt-0.5 size-4 shrink-0 rounded border-input"
                            />
                            <span
                              className="min-w-0 flex-1 [&_a]:underline"
                              dangerouslySetInnerHTML={{ __html: agreement.text }}
                            />
                            {agreement.required !== false ? (
                              <span aria-hidden="true" className="text-destructive">
                                *
                              </span>
                            ) : null}
                          </label>
                        ))}
                        {checkoutAttempted && !allRequiredAgreementsAccepted ? (
                          <p role="alert" className="m-0 text-xs text-destructive">
                            {__("Please agree to all required terms to continue.", "eventkoi-lite")}
                          </p>
                        ) : null}
                      </div>
                    ) : null}
                  </div>
                </div>
                </DialogBody>

                <div className="flex-none border-t border-border bg-background px-5 py-4 sm:px-6">
                  <div className="flex items-center justify-between gap-4 sm:justify-start sm:gap-10">
                    <Button
                      type="submit"
                      aria-busy={isCheckoutLoading ? "true" : "false"}
                      aria-describedby={
                        checkoutError ? checkoutErrorId : undefined
                      }
                      disabled={
                        !canContinueCheckout ||
                        isCheckoutLoading
                      }
                      className="min-w-[160px]"
                    >
                      {isCheckoutLoading ? (
                        <span
                          className="inline-flex items-center gap-2"
                          role="status"
                          aria-live="polite"
                        >
                          <Loader2 className="size-4 animate-spin" />
                          {__("Setting up payment", "eventkoi-lite")}
                        </span>
                      ) : (
                        __("Checkout", "eventkoi-lite")
                      )}
                    </Button>
                    <Button
                      type="button"
                      variant="link"
                      className="isolate relative h-auto p-0 text-muted-foreground hover:text-foreground before:absolute before:-inset-3 before:-z-10 before:content-['']"
                      disabled={isCheckoutLoading}
                      onClick={() => {
                        setCheckoutError("");
                        setDialogStep("tickets");
                      }}
                    >
                      {__("Back", "eventkoi-lite")}
                    </Button>
                  </div>
                </div>
              </form>
            )}
          </DialogContent>
        </Dialog>
      </div>
    </div>
  );
}

// Any link to #buy-tickets (a Button block, for example) opens the ticket
// dialog, like #event-share and #add-to-cal do for their overlays. The event
// comes from the link's data-event-id, from a #buy-tickets-123 style URL, or
// from the query loop row around the link; with none of those the first
// ticket widget on the page is used. When no widget is mounted for that
// event, one is created off-screen so the dialog still opens, for example
// from a button on the front page.
function openTicketsFromLink(event) {
  const link =
    event.target && event.target.closest
      ? event.target.closest('a[href*="#buy-tickets"]')
      : null;
  if (!link) return;
  const hash = String(link.hash || link.getAttribute("href") || "");
  if (!/^#buy-tickets(?:[-_=]\d+)?$/.test(hash)) return;
  const hashId = (hash.match(/[-_=](\d+)$/) || [])[1];
  const row = link.closest("[data-event-id]");
  const wantedId =
    Number(link.getAttribute("data-event-id")) ||
    Number(hashId) ||
    (row ? Number(row.getAttribute("data-event-id")) : 0) ||
    0;
  const wantedInstance =
    Number(link.getAttribute("data-instance-ts")) ||
    (row ? Number(row.getAttribute("data-instance-ts")) : 0) ||
    0;
  const widgets = Array.from(document.querySelectorAll(".eventkoi-tickets"));
  let target = wantedId
    ? widgets.find(
        (el) =>
          Number(el.getAttribute("data-event-id")) === wantedId &&
          (!wantedInstance ||
            Number(el.getAttribute("data-instance-ts") || 0) === wantedInstance),
      )
    : widgets[0];
  if (!target && !wantedId) return;
  event.preventDefault();
  if (target) {
    target.dispatchEvent(new CustomEvent("eventkoi:open-tickets"));
    return;
  }
  const wrapper = document.createElement("div");
  wrapper.className = "eventkoi-front";
  wrapper.hidden = true;
  target = document.createElement("div");
  target.className = "eventkoi-tickets";
  target.setAttribute("data-event-id", String(wantedId));
  target.setAttribute("data-instance-ts", String(wantedInstance));
  target.dataset.eventkoiAutoOpen = "1";
  wrapper.appendChild(target);
  document.body.appendChild(wrapper);
  mountTicketsWidgets();
}

document.addEventListener("click", openTicketsFromLink);

function mountTicketsWidgets() {
  document.querySelectorAll(".eventkoi-tickets").forEach((el) => {
    if (el.dataset.eventkoiMounted) return;
    const eventId = Number(el.getAttribute("data-event-id")) || 0;
    const instanceTs = getInstanceTsFromDom(el);
    const root = createRoot(el);
    root.render(
      <ErrorBoundary>
        <TicketsWidget eventId={eventId} instanceTs={instanceTs} mountEl={el} />
      </ErrorBoundary>,
    );
    el.dataset.eventkoiMounted = "true";
  });
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", mountTicketsWidgets);
} else {
  mountTicketsWidgets();
}
