import { __, sprintf } from "@wordpress/i18n";
import { ConfirmDialog } from "@/components/confirm-dialog";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { useInstanceEditContext } from "@/hooks/InstanceEditContext";
import {
  getEventDateError,
  getInstanceDateError,
} from "@/lib/event-date-errors";
import { listAddress } from "@/lib/list-address";
import { showToast, showToastError } from "@/lib/toast";
import { tourEventSaved, tourHandlePreview } from "@/tour/store";
import apiRequest from "@wordpress/api-fetch";
import { ChevronDown, Loader2 } from "lucide-react";
import { useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";

// Optional: Replace this with lodash.isequal if needed
function deepEqual(a, b) {
  if (a === b) return true;

  if (typeof a !== typeof b) return false;

  if (a && typeof a === "object" && b && typeof b === "object") {
    const aKeys = Object.keys(a);
    const bKeys = Object.keys(b);
    if (aKeys.length !== bKeys.length) return false;

    for (const key of aKeys) {
      if (!Object.prototype.hasOwnProperty.call(b, key) || !deepEqual(a[key], b[key])) {
        return false;
      }
    }
    return true;
  }

  return false;
}

// Set by the server or saved on their own, so a change here is not typing.
const SERVER_FIELDS = [
  "id",
  "wp_status",
  "url",
  "native_edit_url",
  "block_editor_url",
  "has_plugin_fields",
  "tickets",
  "tickets_custom_fields",
  "recurrence_overrides",
];

export function EventNavBar() {
  const location = useLocation();
  const isInstanceEdit = location.pathname.includes("/instances/edit/");

  let instanceCtx = null;
  try {
    // eslint-disable-next-line react-hooks/rules-of-hooks -- Always called; it throws outside the date editor.
    instanceCtx = useInstanceEditContext();
  } catch (e) {
    instanceCtx = null;
  }

  const navigate = useNavigate();

  const {
    event,
    setEvent,
    loading,
    setLoading,
    setIsPublishing,
    setDisableAutoSave,
    setNameError,
    runBeforeSave,
    markSaved,
    pauseDraftSaves,
    resumeDraftSaves,
  } = useEventEditContext();

  const [saving, setSaving] = useState(false);
  const [justSaved, setJustSaved] = useState(false);
  const [otherSave, setOtherSave] = useState(null);
  const hasSavedOnce = useRef(false);
  const isSavingRef = useRef(false);
  const latestEventRef = useRef(event);
  latestEventRef.current = event;

  const isDisabled = saving || loading;

  const handleSaveInstance = async () => {
    if (!instanceCtx?.data || !instanceCtx.eventId || !instanceCtx.timestamp)
      return;

    const dateError = getInstanceDateError(
      instanceCtx.data,
      instanceCtx.timestamp
    );
    if (dateError) {
      showToastError(dateError);
      return;
    }

    setSaving(true);
    try {
      await apiRequest({
        path: `${eventkoi_params.api}/edit_instance`,
        method: "post",
        data: {
          event_id: parseInt(instanceCtx.eventId),
          timestamp: parseInt(instanceCtx.timestamp),
          overrides: instanceCtx.data,
        },
        headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
      });

      setEvent?.((prev) => {
        const overrides = { ...(prev?.recurrence_overrides || {}) };

        overrides[instanceCtx.timestamp] = {
          ...(overrides[instanceCtx.timestamp] || {}),
          ...instanceCtx.data,
          modified_at: new Date().toISOString(),
        };

        return {
          ...prev,
          recurrence_overrides: overrides,
        };
      });

      markSaved?.();
      showToast({ message: __("Single date updated.", "eventkoi-lite") });
      setJustSaved(true);
      setTimeout(() => setJustSaved(false), 3000);
    } catch (err) {
      showToastError(__("Could not save this date. Please try again.", "eventkoi-lite"));
    } finally {
      setSaving(false);
    }
  };

  const handleAction = async (path, data = {}) => {
    setSaving(true);
    try {
      const response = await apiRequest({
        path: `${eventkoi_params.api}/${path}`,
        method: "post",
        data,
        headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
      });
      showToast(response);
      setJustSaved(true);
      setTimeout(() => setJustSaved(false), 3000);
      return response;
    } catch (error) {
      showToastError(
        path === "delete_event"
          ? __("Could not move the event to trash. Please try again.", "eventkoi-lite")
          : path === "duplicate_event"
          ? __("Could not duplicate the event. Please try again.", "eventkoi-lite")
          : __("Could not save the event. Please try again.", "eventkoi-lite")
      );
      throw error;
    } finally {
      setSaving(false);
    }
  };

  // The ID to save into, once a new event is done saving itself.
  const settleDraft = async () => {
    try {
      const eventId = await pauseDraftSaves?.();
      if (eventId || event?.id) return eventId || event.id;
    } catch (error) {
      // Reported below.
    }
    showToastError(__("Could not save the event. Please try again.", "eventkoi-lite"));
    resumeDraftSaves?.();
    return 0;
  };

  // Whether someone else saved this event after it was opened here.
  const findOtherSave = async () => {
    if (!event?.id || !event?.modified_date) return null;
    try {
      const query = new URLSearchParams({
        id: event.id,
        since: event.modified_date,
      });
      const response = await apiRequest({
        path: `${eventkoi_params.api}/event_changed_by?${query}`,
        method: "get",
        headers: { "EVENTKOI-API-KEY": eventkoi_params.api_key },
      });
      return response?.changed ? response : null;
    } catch (error) {
      // Only a warning, so it never stands in the way of saving.
      return null;
    }
  };

  const saveEvent = async (status, replaceOther = false) => {
    if (isSavingRef.current) return;

    const trimmedTitle = (event?.title || "").trim();
    if (!trimmedTitle || "Untitled event" === trimmedTitle) {
      setNameError?.(true);
      showToastError(__("Please enter an event name.", "eventkoi-lite"));
      const nameField = document.getElementById("event-name");
      if (nameField) {
        nameField.scrollIntoView({ behavior: "smooth", block: "center" });
        nameField.focus({ preventScroll: true });
      }
      return;
    }

    const dateError = getEventDateError(event);
    if (dateError) {
      showToastError(dateError);
      return;
    }

    isSavingRef.current = true;
    setSaving(true);

    // Asked before anything is written, because tickets save on their own.
    const other = replaceOther ? null : await findOtherSave();
    if (other) {
      isSavingRef.current = false;
      setSaving(false);
      setOtherSave({ status, name: other.name });
      return;
    }

    if (status === "publish") {
      setDisableAutoSave?.(true);
      setIsPublishing?.(true);
    }

    let saved = false;

    try {
      const eventId = await settleDraft();
      if (!eventId) return;

      try {
        await runBeforeSave?.();
      } catch (error) {
        showToastError(__("Could not save the tickets. Please try again.", "eventkoi-lite"));
        return;
      }

      // Send what is on screen now: a new event may have got its defaults, or
      // more text, while its own save was finishing.
      await new Promise((resolve) => setTimeout(resolve, 10));
      const sent = latestEventRef.current || event;

      let response;
      try {
        response = await handleAction("update_event", {
          event: {
            ...sent,
            tickets: event.tickets,
            tickets_custom_fields: event.tickets_custom_fields,
            recurrence_overrides: event.recurrence_overrides,
            id: eventId,
            wp_status: status,
          },
        });
      } catch (error) {
        return;
      }

      if (response?.id) {
        saved = true;

        // Always trust the server response, except for what was typed while
        // the save was running. That stays, and still counts as unsaved.
        const typed = Object.keys(latestEventRef.current || {}).filter(
          (key) =>
            !SERVER_FIELDS.includes(key) &&
            !deepEqual(latestEventRef.current[key], sent[key]) &&
            !deepEqual(latestEventRef.current[key], response[key])
        );
        const next = { ...response };
        typed.forEach((key) => {
          next[key] = latestEventRef.current[key];
        });
        setEvent?.(next);
        if (!typed.length) {
          markSaved?.();
        }
        tourEventSaved(response);

        // Mark that we have a permanent ID now
        if (!hasSavedOnce.current) {
          hasSavedOnce.current = true;

          // Fix the URL only once
          if (window.location.hash.includes("/events/add/")) {
            window.location.hash = window.location.hash.replace(
              "/events/add/",
              `/events/${response.id}/`
            );
          }
        }
      }
    } finally {
      if (!saved) {
        resumeDraftSaves?.();
      }
      isSavingRef.current = false;
      setSaving(false);
      if (status === "publish") {
        setIsPublishing?.(false);
        setDisableAutoSave?.(false);
      }
    }
  };

  const trashEvent = async () => {
    if (isSavingRef.current) return;
    isSavingRef.current = true;
    setSaving(true);

    try {
      const eventId = await settleDraft();
      if (!eventId) return;
      await handleAction("delete_event", { event_id: eventId });
      navigate(listAddress("/events"));
    } catch (error) {
      resumeDraftSaves?.();
    } finally {
      isSavingRef.current = false;
      setSaving(false);
    }
  };

  const duplicateEvent = async () => {
    if (isSavingRef.current) return;
    isSavingRef.current = true;
    setSaving(true);

    try {
      const eventId = await settleDraft();
      if (!eventId) return;
      const response = await handleAction("duplicate_event", {
        event_id: eventId,
      });
      if (response?.id) {
        window.location.hash = window.location.hash
          .replace("/events/add/", `/events/${response.id}/`)
          .replace(`/events/${eventId}/`, `/events/${response.id}/`);
      }
      setEvent?.(response);
      markSaved?.();
    } catch (error) {
      resumeDraftSaves?.();
    } finally {
      isSavingRef.current = false;
      setSaving(false);
    }
  };

  const hasInstanceChanges =
    isInstanceEdit &&
    instanceCtx?.data &&
    instanceCtx?.originalData &&
    !deepEqual(instanceCtx.data, instanceCtx.originalData);

  return (
    <div className="flex gap-1 md:gap-2">
      {justSaved && (
        <div className="hidden sm:block text-xs text-muted-foreground mr-6 self-center">
          {__("Saved just now", "eventkoi-lite")}
        </div>
      )}

      {isInstanceEdit && instanceCtx ? (
        <>
          {event?.url && instanceCtx?.timestamp && (
            <Button
              variant="link"
              onClick={() =>
                window.open(
                  `${event.url}?instance=${instanceCtx.timestamp}`,
                  "_blank"
                )
              }
            >
              {__("Preview", "eventkoi-lite")}
            </Button>
          )}

          <Button
            variant="ghost"
            onClick={() => {
              instanceCtx.resetData();
              showToast({ message: __("Changes reverted.", "eventkoi-lite") });
            }}
            disabled={!hasInstanceChanges}
          >
            {__("Reset", "eventkoi-lite")}
          </Button>

          <Button
            disabled={!hasInstanceChanges || saving}
            onClick={handleSaveInstance}
          >
            {saving ? (
              <span className="flex items-center gap-2">
                <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin" />
                <span className="max-sm:sr-only">{__("Saving...", "eventkoi-lite")}</span>
              </span>
            ) : (
              <>
                <span className="sm:hidden">{__("Save", "eventkoi-lite")}</span>
                <span className="hidden sm:inline">{__("Save instance", "eventkoi-lite")}</span>
              </>
            )}
          </Button>
        </>
      ) : (
        <>
          {event?.wp_status === "draft" && (
            <Button
              variant="ghost"
              className="hidden sm:inline-flex"
              disabled={isDisabled}
              onClick={() => saveEvent("draft")}
            >
              {__("Save draft", "eventkoi-lite")}
            </Button>
          )}
          <Button
            variant="link"
            disabled={isDisabled || !event?.url}
            onClick={() => {
              if (tourHandlePreview(event)) return;
              window.open(event?.url, "_blank");
            }}
            data-ek-tour="preview"
          >
            {__("Preview", "eventkoi-lite")}
          </Button>
          <div className="flex items-center gap-[1px]">
            <Button
              variant="default"
              className="rounded-r-none"
              disabled={isDisabled}
              onClick={() => saveEvent("publish")}
              data-ek-tour="publish"
              data-ek-published={event?.wp_status === "publish" ? "" : undefined}
            >
              {saving ? (
                <span className="flex items-center gap-2">
                  <Loader2 aria-hidden="true" className="h-4 w-4 animate-spin" />
                  <span className="max-sm:sr-only">{__("Saving...", "eventkoi-lite")}</span>
                </span>
              ) : event?.wp_status === "draft" ? (
                __("Publish", "eventkoi-lite")
              ) : (
                __("Save", "eventkoi-lite")
              )}
            </Button>
            <DropdownMenu modal={false}>
              <DropdownMenuTrigger asChild>
                <Button
                  variant="default"
                  size="icon"
                  className="rounded-l-none"
                  disabled={isDisabled}
                  aria-label={__("More actions", "eventkoi-lite")}
                >
                  <ChevronDown className="w-4 h-4" aria-hidden="true" />
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent className="w-56 z-[510000]" align="end">
                {/* <DropdownMenuItem>Schedule publish</DropdownMenuItem> */}
                {event?.wp_status === "draft" && (
                  <DropdownMenuItem
                    className="sm:hidden"
                    disabled={isDisabled}
                    onClick={() => saveEvent("draft")}
                  >
                    {__("Save draft", "eventkoi-lite")}
                  </DropdownMenuItem>
                )}
                <DropdownMenuItem
                  disabled={!event?.id}
                  onClick={duplicateEvent}
                >
                  {__("Create duplicate event", "eventkoi-lite")}
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                {event?.wp_status === "publish" && (
                  <DropdownMenuItem onClick={() => saveEvent("draft")}>
                    {__("Unpublish", "eventkoi-lite")}
                  </DropdownMenuItem>
                )}
                <DropdownMenuItem
                  disabled={!event?.id}
                  className="text-destructive focus:text-destructive"
                  onClick={trashEvent}
                >
                  {__("Move to trash", "eventkoi-lite")}
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </>
      )}
      <ConfirmDialog
        open={!!otherSave}
        onOpenChange={(open) => {
          if (!open) setOtherSave(null);
        }}
        icon={null}
        tone="default"
        title={__("Someone else changed this event", "eventkoi-lite")}
        description={
          otherSave?.name
            ? sprintf(
                /* translators: %s: name of the other person. */
                __(
                  "%s saved changes after you opened it. Saving now replaces them with yours.",
                  "eventkoi-lite"
                ),
                otherSave.name
              )
            : __(
                "Changes were saved after you opened it. Saving now replaces them with yours.",
                "eventkoi-lite"
              )
        }
        confirmLabel={__("Save mine anyway", "eventkoi-lite")}
        cancelLabel={__("Keep editing", "eventkoi-lite")}
        onConfirm={() => {
          const { status } = otherSave;
          setOtherSave(null);
          saveEvent(status, true);
        }}
      />
    </div>
  );
}
