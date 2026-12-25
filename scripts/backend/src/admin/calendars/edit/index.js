import { CalendarHeader } from "@/components/calendar/calendar-header";
import { CalendarTabs } from "@/components/calendar/calendar-tabs";
import { LoadError } from "@/components/empty-state/LoadError";
import { NotFound } from "@/components/empty-state/NotFound";
import { isMissingError } from "@/lib/is-missing-error";
import { useEditorGuard } from "@/components/unsaved-changes";
import { Wrapper } from "@/components/wrapper";
import { useSettings } from "@/hooks/SettingsContext";
import { cn } from "@/lib/utils";
import { __ } from "@wordpress/i18n";
import apiRequest from "@wordpress/api-fetch";
import { useCallback, useEffect, useRef, useState } from "react";
import { Outlet, useLocation, useNavigate, useParams } from "react-router-dom";
import { toast } from "sonner";

export function CalendarEdit() {
  const navigate = useNavigate();
  const location = useLocation();
  const { settings, refreshSettings } = useSettings();
  const { id } = useParams();

  const [loading, setLoading] = useState(true);
  const [calendar, setCalendar] = useState(null);
  const [notFound, setNotFound] = useState(false);
  const [loadFailed, setLoadFailed] = useState(false);
  // Goes up whenever the open calendar is what the server has.
  const [savedVersion, setSavedVersion] = useState(0);
  const markSaved = () => setSavedVersion((version) => version + 1);

  // Panels that keep their own unsaved state (the plugin fields embed) save
  // before the calendar does, so one Save covers everything.
  const beforeSaveHandlersRef = useRef([]);

  const registerBeforeSave = useCallback((handler) => {
    if (typeof handler !== "function") return () => {};
    beforeSaveHandlersRef.current = [...beforeSaveHandlersRef.current, handler];
    return () => {
      beforeSaveHandlersRef.current = beforeSaveHandlersRef.current.filter(
        (entry) => entry !== handler
      );
    };
  }, []);

  const runBeforeSave = useCallback(async () => {
    for (const handler of beforeSaveHandlersRef.current) {
      await handler();
    }
  }, []);

  const parent = location.pathname?.split("/");
  const view = parent[3];
  const calendarId = parseInt(id) || 0;

  const { dialog: leaveDialog } = useEditorGuard(calendar, {
    version: savedVersion,
    enabled: !!calendar && !notFound,
    staysOn: (url) => url.hash.startsWith(`#/calendars/${id}/`),
  });

  const showToast = (response) => {
    if (!response.message) return;

    const toastId = toast(
      <div
        className="flex items-center cursor-pointer active:ring-2 active:ring-ring active:ring-offset-2 bg-[#222222] rounded-sm border-0 font-medium justify-between p-4 gap-4 text-sm leading-5 text-primary-foreground w-60"
        onClick={() => toast.dismiss(toastId)}
      >
        {response.message}
        {response.url && (
          <div
            onClick={() => window.open(response.url, "_blank")}
            className="underline underline-offset-2 hover:no-underline"
          >
            {__("View event", "eventkoi-lite")}
          </div>
        )}
      </div>,
      { duration: 4000 }
    );
  };

  const getCalendar = async () => {
    try {
      const response = await apiRequest({
        path: `${eventkoi_params.api}/calendar?id=${calendarId}`,
        method: "get",
      });
      setCalendar(response);
      markSaved();
    } catch (error) {
      if (isMissingError(error)) {
        setNotFound(true);
      } else {
        setLoadFailed(true);
      }
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (!view) {
      navigate("main");
    }
  }, [location]);

  useEffect(() => {
    const initNewCalendar = async () => {
      const newSettings = await refreshSettings();

      // Build the default calendar using current fresh settings
      const defaultStartDay = (() => {
        const orderedKeys = [
          "monday",
          "tuesday",
          "wednesday",
          "thursday",
          "friday",
          "saturday",
          "sunday",
        ];
        const dayIndex = parseInt(newSettings?.week_starts_on ?? "0", 10);
        return orderedKeys[dayIndex] ?? "monday";
      })();

      setCalendar({
        ...eventkoi_params.new_calendar,
        startday: defaultStartDay, // inject fresh default
        day_start_time: newSettings?.day_start_time || "07:00",
      });

      setLoading(false);
    };

    if (!calendarId) {
      navigate("/calendars", { replace: true });
      return;
    } else {
      getCalendar();
    }
  }, []);

  // BLOCK render until everything is ready
  if (loading || !settings || (!calendar && !calendarId)) {
    return null;
  }

  if (loadFailed) {
    return <LoadError message={__("Failed to load the calendar.", "eventkoi-lite")} />;
  }

  if (notFound || (calendarId && !calendar?.id)) {
    return <NotFound type="calendar" />;
  }

  return (
    <>
      <CalendarHeader
        loading={loading}
        setLoading={setLoading}
        calendar={calendar}
        setCalendar={setCalendar}
        runBeforeSave={runBeforeSave}
        markSaved={markSaved}
      />
      <Wrapper>
        <div
          className={cn(
            "w-full mx-auto items-start gap-6",
            "grid grid-cols-1 md:grid-cols-[180px_1fr]"
          )}
        >
          <CalendarTabs
            calendar={calendar}
            setCalendar={setCalendar}
            location={location}
          />
          <div className="grid">
            <Outlet context={[calendar, setCalendar, registerBeforeSave]} />
          </div>
        </div>
        <div className="h-10" />
      </Wrapper>
      {leaveDialog}
    </>
  );
}
