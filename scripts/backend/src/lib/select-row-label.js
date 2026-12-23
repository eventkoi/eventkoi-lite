import { __, sprintf } from "@wordpress/i18n";

/**
 * Name for a row's checkbox, so a list does not read "Select row" every time.
 *
 * @param {string} name What the row is about.
 * @return {string} Label.
 */
export const selectRowLabel = (name) =>
  name
    ? sprintf(
        /* translators: %s: name of the event, order, field or person in the row. */
        __("Select %s", "eventkoi-lite"),
        name
      )
    : __("Select row", "eventkoi-lite");
