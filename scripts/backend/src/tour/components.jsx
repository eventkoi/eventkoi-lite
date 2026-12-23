import { __, sprintf } from "@wordpress/i18n";
import { ArrowRight, BookOpen, Inbox, Loader2, X } from "lucide-react";
import { forwardRef, useEffect, useRef, useState } from "react";

import { LogoIcon } from "@/components/logo-icon";
import { hideHelp, subscribeEmail, tourContext } from "@/tour/store";

// The pointer with click rays shown on steps that ask for a click.
export function ClickIcon() {
  return (
    <svg
      className="ek-tour-click"
      xmlns="http://www.w3.org/2000/svg"
      width="18"
      height="18"
      viewBox="0 0 18 18"
      fill="none"
      aria-hidden="true"
    >
      <path d="M10.5 3.07495L9 4.49995" />
      <path d="M3.82502 5.9999L1.65002 5.3999" />
      <path d="M4.50001 9L3.07501 10.5" />
      <path d="M5.40002 1.6499L6.00002 3.8249" />
      <path d="M6.77774 7.26749C6.74866 7.19898 6.74071 7.12334 6.75491 7.05028C6.76911 6.97722 6.80481 6.91007 6.85744 6.85744C6.91007 6.80481 6.97722 6.76911 7.05028 6.75491C7.12334 6.74071 7.19898 6.74866 7.26749 6.77774L15.5175 10.1527C15.5909 10.1829 15.6529 10.2355 15.6945 10.3031C15.7361 10.3707 15.7552 10.4497 15.749 10.5288C15.7429 10.608 15.7117 10.6831 15.6602 10.7434C15.6086 10.8037 15.5392 10.8461 15.462 10.8645L12.2002 11.6452C12.0656 11.6774 11.9425 11.7462 11.8445 11.844C11.7466 11.9419 11.6776 12.0649 11.6452 12.1995L10.8652 15.462C10.8471 15.5395 10.8047 15.6091 10.7443 15.6609C10.6839 15.7128 10.6086 15.744 10.5293 15.7502C10.4499 15.7564 10.3707 15.7372 10.303 15.6953C10.2353 15.6535 10.1827 15.5912 10.1527 15.5175L6.77774 7.26749Z" />
    </svg>
  );
}

function CloseButton({ onClick, label }) {
  return (
    <button
      type="button"
      className="ek-tour-close"
      onClick={onClick}
      aria-label={label || __("Close tour", "eventkoi-lite")}
    >
      <X aria-hidden="true" />
    </button>
  );
}

// A bottom sheet is placed by the stylesheet; other cards by the measured
// position next to their anchor.
function sheetOrPosition(position) {
  if (position?.sheet) return { visibility: "visible" };
  return {
    top: position?.top ?? -9999,
    left: position?.left ?? -9999,
    visibility: position ? "visible" : "hidden",
  };
}

// Phones and small tablets, where WordPress collapses its admin menu.
const SMALL_SCREEN = "(max-width: 1100px)";

function useSmallScreen() {
  const query = () =>
    typeof window !== "undefined" && window.matchMedia
      ? window.matchMedia(SMALL_SCREEN)
      : null;
  const [small, setSmall] = useState(() => !!query()?.matches);

  useEffect(() => {
    const list = query();
    if (!list) return undefined;
    const update = () => setSmall(list.matches);
    list.addEventListener("change", update);
    return () => list.removeEventListener("change", update);
  }, []);

  return small;
}

function Lines({ body }) {
  const lines = Array.isArray(body) ? body : [body];
  return (
    <p className="ek-tour-body">
      {lines.map((line, index) => (
        <span key={index} className="ek-tour-line">
          {line}
        </span>
      ))}
    </p>
  );
}

/**
 * A tour popover.
 */
export const Popover = forwardRef(function Popover(
  { step, def, position, onClose, onBack, onNext },
  ref
) {
  // A step that asks for a click on a menu the screen hides (phones) gets a
  // button to that page instead.
  const goTo = def.goTo && position && !position.arrow ? def.goTo : null;
  const hasFooter = !!(
    def.counter ||
    def.back ||
    def.next ||
    def.nextClicks ||
    goTo
  );
  const arrowStyle =
    position?.arrow === "left"
      ? { top: position.arrowOffset }
      : position?.arrow === "top"
      ? { left: position.arrowOffset }
      : null;

  // Take the keyboard to each new card, but never out of a box being typed in.
  const titleRef = useRef(null);
  const ready = !!position;
  useEffect(() => {
    const active = document.activeElement;
    if (
      ready &&
      !active?.isContentEditable &&
      !active?.matches?.("input, textarea, select, iframe")
    ) {
      titleRef.current?.focus({ preventScroll: true });
    }
  }, [ready]);

  return (
    <div
      ref={ref}
      className={`ek-tour-pop${position?.arrow ? ` ek-tour-pop--arrow-${position.arrow}` : ""}${position?.sheet ? " ek-tour-pop--sheet" : ""}`}
      style={sheetOrPosition(position)}
      role="dialog"
      aria-labelledby={`ek-tour-title-${step}`}
    >
      {arrowStyle && <span className="ek-tour-arrow" style={arrowStyle} />}
      <CloseButton onClick={onClose} />
      {def.click && <ClickIcon />}
      <h2
        ref={titleRef}
        tabIndex={-1}
        className="ek-tour-title"
        id={`ek-tour-title-${step}`}
      >
        {def.title}
      </h2>
      <Lines body={def.body} />
      {hasFooter && (
        <div className="ek-tour-footer">
          <span className="ek-tour-counter">
            {def.counter
              ? sprintf(
                  /* translators: 1: current step, 2: number of steps. */
                  __("%1$s of %2$s", "eventkoi-lite"),
                  def.counter[0],
                  def.counter[1]
                )
              : ""}
          </span>
          <span className="ek-tour-actions">
            {def.back && (
              <button type="button" className="ek-tour-back" onClick={onBack}>
                {__("Back", "eventkoi-lite")}
              </button>
            )}
            {(def.next || def.nextClicks) && (
              <button type="button" className="ek-tour-next" onClick={onNext}>
                {def.nextLabel || __("Next", "eventkoi-lite")}
              </button>
            )}
            {goTo && !def.next && !def.nextClicks && (
              <button
                type="button"
                className="ek-tour-next"
                onClick={() => {
                  window.location.hash = `#${goTo}`;
                }}
              >
                {__("Next", "eventkoi-lite")}
              </button>
            )}
          </span>
        </div>
      )}
    </div>
  );
});

/**
 * Step 1: the welcome from Lesley on the Plugins page.
 */
export const WelcomePopover = forwardRef(function WelcomePopover(
  { def, position, onClose, onBegin, starting, error },
  ref
) {
  const ctx = tourContext();
  const arrowStyle =
    position?.arrow === "left" ? { top: position.arrowOffset } : null;

  return (
    <div
      ref={ref}
      className={`ek-tour-pop ek-tour-pop--welcome${position?.arrow ? ` ek-tour-pop--arrow-${position.arrow}` : ""}${position?.sheet ? " ek-tour-pop--sheet" : ""}`}
      style={sheetOrPosition(position)}
      role="dialog"
      aria-labelledby="ek-tour-title-1"
    >
      {arrowStyle && <span className="ek-tour-arrow" style={arrowStyle} />}
      <CloseButton onClick={onClose} />
      <h2 className="ek-tour-title" id="ek-tour-title-1">
        {def.title}
      </h2>
      <Lines body={def.body} />
      <div className="ek-tour-person">
        <img src={ctx.avatar} alt="" width="40" height="40" />
        <span>
          <strong>{__("Lesley Sim", "eventkoi-lite")}</strong>
          <span>{__("Co-founder, EventKoi", "eventkoi-lite")}</span>
        </span>
      </div>
      <button
        type="button"
        className="ek-tour-begin"
        onClick={onBegin}
        disabled={starting}
        aria-busy={starting}
      >
        {starting && <Loader2 className="ek-tour-spin" aria-hidden="true" />}
        {ctx.setupUrl
          ? __("Get started", "eventkoi-lite")
          : __("Begin tour", "eventkoi-lite")}
      </button>
      {error && (
        <p className="ek-tour-error" role="alert">
          {__("The tour could not start. Please try again.", "eventkoi-lite")}
        </p>
      )}
    </div>
  );
});

/**
 * Continue Tour, shown on EventKoi pages other than the one the current step
 * is on, so an admin who left mid-tour can pick it up again.
 */
export function ResumeButton({ onClick }) {
  return (
    <button
      type="button"
      className="ek-tour-resume"
      onClick={onClick}
    >
      {__("Continue tour", "eventkoi-lite")}
      <ArrowRight aria-hidden="true" />
    </button>
  );
}

/**
 * The Need more help box in the bottom right corner.
 */
export function HelpBox() {
  const ctx = tourContext();
  const small = useSmallScreen();
  // Small screens start with a compact button, so the box does not cover the
  // page; it opens on tap and closes back to the button.
  const [open, setOpen] = useState(!small);

  useEffect(() => {
    setOpen(!small);
  }, [small]);

  if (!open) {
    return (
      <button
        type="button"
        className="ek-tour-help-pill"
        aria-expanded="false"
        onClick={() => setOpen(true)}
      >
        <LogoIcon width="12" height="16" />
        {__("Need more help?", "eventkoi-lite")}
      </button>
    );
  }

  return (
    <aside className="ek-tour-help" aria-label={__("Need more help?", "eventkoi-lite")}>
      <div className="ek-tour-help-head">
        <LogoIcon width="14" height="18" />
        <span className="ek-tour-help-title">
          {__("Need more help?", "eventkoi-lite")}
        </span>
        <CloseButton
          onClick={small ? () => setOpen(false) : hideHelp}
          label={__("Close help", "eventkoi-lite")}
        />
      </div>
      <a
        className="ek-tour-help-link"
        href={ctx.guideUrl}
        target="_blank"
        rel="noopener noreferrer"
      >
        <BookOpen aria-hidden="true" />
        {__("Read setup guide", "eventkoi-lite")}
        <span className="screen-reader-text">
          {" "}
          ({__("opens in new tab", "eventkoi-lite")})
        </span>
      </a>
      <a
        className="ek-tour-help-link"
        href={ctx.supportUrl}
        target="_blank"
        rel="noopener noreferrer"
      >
        <Inbox aria-hidden="true" />
        {__("Contact support", "eventkoi-lite")}
        <span className="screen-reader-text">
          {" "}
          ({__("opens in new tab", "eventkoi-lite")})
        </span>
      </a>
    </aside>
  );
}

/**
 * Step 14: You made it, with the email signup.
 */
export function FinalModal({ onClose, onDone }) {
  const ctx = tourContext();
  // WordPress hands booleans over as "1" or "", so read the flag loosely.
  // Older pages without the flag keep the signup.
  const signupOn =
    ctx.signup === undefined || (!!ctx.signup && ctx.signup !== "0");
  const [email, setEmail] = useState(ctx.email || "");
  const [status, setStatus] = useState("idle");
  const [message, setMessage] = useState("");
  const dialogRef = useRef(null);

  // Move focus into the dialog so screen readers announce it.
  useEffect(() => {
    dialogRef.current?.focus();
  }, []);

  // The form goes away once sent, so keep focus inside the box.
  const sentRef = useRef(null);
  useEffect(() => {
    if (status === "sent") sentRef.current?.focus();
  }, [status]);

  const submit = async (event) => {
    event.preventDefault();
    if (status === "sending") return;

    setStatus("sending");
    setMessage("");

    try {
      await subscribeEmail(email.trim());
      setStatus("sent");
      onDone();
    } catch (error) {
      setStatus("error");
      setMessage(
        error?.message ||
          __("Something went wrong. Please try again.", "eventkoi-lite")
      );
    }
  };

  return (
    <div className="ek-tour-overlay">
      <div
        ref={dialogRef}
        className="ek-tour-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ek-tour-final-title"
        tabIndex={-1}
        onKeyDown={(event) => {
          if (event.key === "Escape") {
            event.stopPropagation();
            onClose();
            return;
          }
          if (event.key !== "Tab") return;
          const stops = [
            ...dialogRef.current.querySelectorAll(
              "a[href], button:not([disabled]), input:not([disabled])"
            ),
          ];
          const first = stops[0];
          const last = stops[stops.length - 1];
          const active = document.activeElement;
          if (event.shiftKey && (active === first || active === dialogRef.current)) {
            event.preventDefault();
            last?.focus();
          } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first?.focus();
          }
        }}
      >
        <button
          type="button"
          className="ek-tour-close ek-tour-close--modal"
          onClick={onClose}
          aria-label={__("Close", "eventkoi-lite")}
        >
          <X aria-hidden="true" />
        </button>
        <div className="ek-tour-modal-side">
          <img src={ctx.avatar} alt="" width="108" height="106" />
          <strong>{__("Lesley Sim", "eventkoi-lite")}</strong>
          <span>{__("Co-founder, EventKoi", "eventkoi-lite")}</span>
        </div>
        <div className="ek-tour-modal-main">
          <h2 id="ek-tour-final-title">
            {__("You made it! Welcome onboard! 🥳", "eventkoi-lite")}
          </h2>
          <p>
            {__(
              "We built EventKoi to be fast, modern and built for today’s WordPress with the block editor and page builders.",
              "eventkoi-lite"
            )}
          </p>
          <p>{__("I sincerely hope you enjoy using it.", "eventkoi-lite")}</p>
          <img
            className="ek-tour-signature"
            src={ctx.signature}
            alt={__("Lesley Sim", "eventkoi-lite")}
            width="122"
            height="28"
          />
          <p className="ek-tour-sign-name">{__("Lesley Sim", "eventkoi-lite")}</p>
          {!signupOn ? (
            <button
              type="button"
              className="ek-tour-begin ek-tour-done"
              onClick={onClose}
            >
              {__("Done", "eventkoi-lite")}
            </button>
          ) : (
          <>
          <p>
            {__(
              "P.S. I’ve handpicked a list of our best tutorials to help you get the most out of EventKoi.",
              "eventkoi-lite"
            )}
          </p>
          <p>{__("Would you like me to email it to you?", "eventkoi-lite")}</p>
          {status === "sent" ? (
            <p className="ek-tour-sent" role="status" ref={sentRef} tabIndex={-1}>
              {__("Thanks! Check your inbox.", "eventkoi-lite")}
            </p>
          ) : (
            <form className="ek-tour-form" onSubmit={submit}>
              <label className="ek-tour-label" htmlFor="ek-tour-email">
                {__("Email address", "eventkoi-lite")}
              </label>
              <input
                id="ek-tour-email"
                type="email"
                required
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                autoComplete="email"
              />
              <button type="submit" disabled={status === "sending"}>
                {status === "sending" && (
                  <Loader2 className="ek-tour-spin" aria-hidden="true" />
                )}
                {__("Email me", "eventkoi-lite")}
              </button>
              {status === "error" && (
                <p className="ek-tour-error" role="alert">
                  {message}
                </p>
              )}
            </form>
          )}
          </>
          )}
        </div>
      </div>
    </div>
  );
}
