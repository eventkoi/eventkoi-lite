import { __ } from "@wordpress/i18n";
import { useEffect, useLayoutEffect, useRef, useState } from "react";

import { PencilLine } from "lucide-react";

import { Panel } from "@/components/panel";

export function CalendarName({ calendar, setCalendar }) {
  const focusRef = useRef(null);
  const [error, setError] = useState(false);

  const updateCalendarName = (e) => {
    var value = e.currentTarget.textContent.trim();
    // Browsers leave a line break behind, which would hide the hint.
    if (!value) {
      e.currentTarget.textContent = "";
    }
    setCalendar((prevState) => ({
      ...prevState,
      name: value,
    }));

    if (value) {
      e.currentTarget.classList.remove("eventkoi-error");
      setError(false);
    } else {
      e.currentTarget.classList.add("eventkoi-error");
      setError(true);
    }
  };

  const setEndOfContenteditable = (contentEditableElement) => {
    var range, selection;
    if (document.createRange) {
      //Firefox, Chrome, Opera, Safari, IE 9+
      range = document.createRange(); //Create a range (a range is a like the selection but invisible)
      range.selectNodeContents(contentEditableElement); //Select the entire contents of the element with the range
      range.collapse(false); //collapse the range to the end point. false means collapse to end rather than the start
      selection = window.getSelection(); //get the selection object (allows you to change selection)
      selection.removeAllRanges(); //remove any selections already made
      selection.addRange(range); //make the range you have just created the visible selection
    } else if (document.selection) {
      //IE 8 and lower
      range = document.body.createTextRange(); //Create a range (a range is a like the selection but invisible)
      range.moveToElementText(contentEditableElement); //Select the entire contents of the element with the range
      range.collapse(false); //collapse the range to the end point. false means collapse to end rather than the start
      range.select(); //Select the range (make it the visible selection
    }
  };

  useEffect(() => {
    if (focusRef.current && calendar.name?.length === 0) {
      focusRef.current.focus();
    }
  }, []);

  // The name is saved to state as it is typed, like the event title, so the
  // Publish button is ready before the field loses focus. The field's text is
  // only rewritten when the saved name really differs, so the cursor stays put
  // while typing.
  useLayoutEffect(() => {
    const el = focusRef.current;
    if (!el) return;
    const next = calendar?.name || "";
    if (el.textContent.trim() !== next) {
      el.textContent = next;
    }
  }, [calendar?.name]);

  return (
    <Panel className="flex-row items-center flex-wrap gap-y-1">
      <div
        ref={focusRef}
        id="calendar-name"
        className="inline-block min-w-[220px] max-w-full rounded-md px-3 py-2 cursor-text font-medium text-lg border border-input bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        contentEditable
        spellCheck={false}
        placeholder={__("Enter calendar name", "eventkoi-lite")}
        suppressContentEditableWarning
        onInput={(e) => updateCalendarName(e)}
        onBlur={(e) => updateCalendarName(e)}
        onKeyDown={(e) => e.key === "Enter" && updateCalendarName(e)}
      />
      <div
        onClick={() => {
          var elem = document.getElementById("calendar-name");
          setEndOfContenteditable(elem);
          focusRef.current.focus();
        }}
        className="cursor-pointer inline-flex items-center gap-x-1"
      >
        <PencilLine aria-hidden="true" className="w-3.5 h-3.5 text-ring" />
        <span className="text-xs">{__("Click to edit", "eventkoi-lite")}</span>
      </div>
      {error && (
        <p className="w-full text-xs text-[#d13d3d]">
          {__("Please enter a calendar name.", "eventkoi-lite")}
        </p>
      )}
    </Panel>
  );
}
