"use client";

import { ConfirmDialog } from "@/components/confirm-dialog";
import { Panel } from "@/components/panel";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { RichTextEditor } from "@/components/ui/rich-text-editor";
import { useEventEditContext } from "@/hooks/EventEditContext";
import { showStaticToast } from "@/lib/toast";
import { __ } from "@wordpress/i18n";
import { FileText } from "lucide-react";
import { useEffect, useRef, useState } from "react";

export function EventDescription({ isInstance = false, value, onChange }) {
  const { event: contextEvent, setEvent: contextSetEvent } =
    useEventEditContext();
  const event = isInstance ? null : contextEvent;
  const setEvent = isInstance ? null : contextSetEvent;
  const editorIdRef = useRef(
    `event-description-${Math.random().toString(36).slice(2, 10)}`
  );
  const editorId = editorIdRef.current;

  const currentValue = isInstance ? value || "" : event?.description || "";
  const handleChange = (content) => {
    if (isInstance && onChange) {
      onChange(content);
      return;
    }
    setEvent?.((p) => ({ ...p, description: content }));
  };

  // The block editor works on the event as a whole, so a single date of a
  // recurring event keeps the simple editor.
  const blockEditorUrl = isInstance ? "" : event?.block_editor_url || "";
  const usesBlocks =
    !isInstance &&
    event?.has_block_description === true &&
    !event?.clear_block_description;

  // The description as it was last loaded or saved. The block editor opens
  // on what is saved, so text typed here since then would not come along.
  const savedRef = useRef({ key: "", description: "" });
  const savedKey = `${event?.id || 0}:${event?.modified_date || ""}`;
  if (savedRef.current.key !== savedKey) {
    savedRef.current = { key: savedKey, description: currentValue };
  }

  // Once a save has handed the description back to this editor, the request
  // to do so has been carried out.
  useEffect(() => {
    if (event?.clear_block_description && event?.has_block_description === false) {
      setEvent?.((p) => {
        const { clear_block_description: _done, ...rest } = p;
        return rest;
      });
    }
  }, [event?.clear_block_description, event?.has_block_description, setEvent]);

  const openBlockEditor = () => {
    if (!blockEditorUrl) {
      return;
    }
    if (!usesBlocks && currentValue !== savedRef.current.description) {
      showStaticToast(
        __("Save the event first, then open the block editor.", "eventkoi-lite")
      );
      return;
    }
    window.open(blockEditorUrl, "_blank", "noopener");
  };

  const [confirmSimple, setConfirmSimple] = useState(false);
  const useSimpleEditor = () => setConfirmSimple(true);

  return (
    <Panel className="p-0">
      <Label htmlFor={editorId}>{__("Event description", "eventkoi-lite")}</Label>
      <div className="text-muted-foreground mb-2">
        {__("Tell people what your event is about.", "eventkoi-lite")}
      </div>
      {usesBlocks ? (
        <div className="rounded-md border border-input bg-muted/40 p-4 text-sm">
          <p className="m-0">
            {__("This description is built in the block editor.", "eventkoi-lite")}
          </p>
          <div className="mt-3 flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" onClick={openBlockEditor}>
              {__("Edit in block editor", "eventkoi-lite")}
            </Button>
            <Button type="button" variant="link" onClick={useSimpleEditor}>
              {__("Use the simple editor instead", "eventkoi-lite")}
            </Button>
          </div>
        </div>
      ) : (
        <RichTextEditor
          id={editorId}
          value={currentValue}
          onChange={handleChange}
          height={400}
          allowVideoEmbeds
          onEditInBlocks={blockEditorUrl ? openBlockEditor : undefined}
        />
      )}
      <ConfirmDialog
        open={confirmSimple}
        onOpenChange={setConfirmSimple}
        tone="default"
        icon={<FileText className="h-5 w-5 text-foreground" aria-hidden="true" />}
        title={__("Go back to the simple editor?", "eventkoi-lite")}
        description={__(
          "The text is kept, and the blocks are removed when you save the event.",
          "eventkoi-lite"
        )}
        confirmLabel={__("Use the simple editor", "eventkoi-lite")}
        onConfirm={() => {
          setConfirmSimple(false);
          setEvent?.((p) => ({ ...p, clear_block_description: true }));
        }}
      />
    </Panel>
  );
}
