/**
 * Ref for a locked preview: nothing in it can be reached with the mouse, the
 * keyboard or a screen reader.
 *
 * @param {HTMLElement|null} node Preview wrapper.
 */
export const makeInert = (node) => {
  if (node) node.inert = true;
};
