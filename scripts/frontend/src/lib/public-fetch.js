/**
 * Fetch for public pages that may be served from a page cache.
 *
 * WordPress refuses a request whose nonce has expired, even from a visitor who
 * needs none, and a cached page keeps its nonce for as long as the cache does.
 * WordPress refuses before anything is saved, so sending the request again is safe.
 */
import { resolvePublicRestUrl } from "@/lib/public-api";

let currentNonce = null;
let pendingNonce = null;

const isExpiredNonce = async (response) => {
  if (response.status !== 403) {
    return false;
  }
  try {
    const body = await response.clone().json();
    return body?.code === "rest_cookie_invalid_nonce";
  } catch (e) {
    return false;
  }
};

// WordPress answers signed-in users with the bare nonce, EventKoi answers
// visitors with JSON. Anything else, such as a firewall page, is not a nonce.
const readNonce = (text) => {
  let value = String(text || "").trim();
  if (value.startsWith("{")) {
    // The login ended: going on would save a signed-in user's reply as a guest's.
    if (window.eventkoi_params?.rsvp_user?.id) {
      return "";
    }
    try {
      value = JSON.parse(value)?.data?.nonce || "";
    } catch (e) {
      value = "";
    }
  }
  return /^[a-f0-9]{10}$/.test(value) ? value : "";
};

const fetchNonce = async () => {
  const url = window.eventkoi_params?.ajax_url;
  if (!url) {
    return "";
  }
  try {
    const response = await fetch(url, {
      method: "POST",
      credentials: "same-origin",
      body: new URLSearchParams({ action: "rest-nonce" }),
    });
    return response.ok ? readNonce(await response.text()) : "";
  } catch (e) {
    return "";
  }
};

const refreshNonce = () => {
  if (!pendingNonce) {
    pendingNonce = fetchNonce().finally(() => {
      pendingNonce = null;
    });
  }
  return pendingNonce;
};

const send = (path, options, nonce) =>
  fetch(resolvePublicRestUrl(path), {
    ...options,
    headers: {
      ...(options.headers || {}),
      ...(nonce ? { "X-WP-Nonce": nonce } : {}),
    },
  });

export default async function publicFetch(path, options = {}) {
  if (currentNonce === null) {
    currentNonce = window.eventkoi_params?.nonce || "";
  }

  const response = await send(path, options, currentNonce);
  if (!currentNonce || !(await isExpiredNonce(response))) {
    return response;
  }

  // A fresh nonce keeps a signed-in user signed in.
  const fresh = await refreshNonce();
  if (fresh) {
    const retried = await send(path, options, fresh);
    if (!(await isExpiredNonce(retried))) {
      currentNonce = fresh;
      return retried;
    }
  }

  // Never carry on as a visitor when the page was made for a signed-in user.
  return window.eventkoi_params?.rsvp_user?.id
    ? response
    : send(path, options, "");
}
