/**
 * Whether a failed request means the item does not exist. Server errors,
 * expired sessions and lost connections say nothing about the item.
 *
 * @param {Object} error Error thrown by apiFetch.
 * @return {boolean} True when the server answered that there is no such item.
 */
export function isMissingError(error) {
  return [400, 404, 410].includes(Number(error?.data?.status || 0));
}
