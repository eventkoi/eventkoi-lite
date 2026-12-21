import { Button } from "@/components/ui/button";
import { __ } from "@wordpress/i18n";

/**
 * Shown when a request failed, so it is not mistaken for missing data.
 *
 * @param {Object}   props
 * @param {string}   props.message What failed to load.
 * @param {Function} props.onRetry Loads it again; reloads the page by default.
 */
export function LoadError({ message, onRetry }) {
  return (
    <div
      role="alert"
      className="flex flex-1 flex-col items-center justify-center py-20 px-4 gap-4 text-center"
    >
      <p className="text-sm text-muted-foreground">{message}</p>
      <Button
        variant="outline"
        onClick={() => (onRetry ? onRetry() : window.location.reload())}
      >
        {__("Try again", "eventkoi-lite")}
      </Button>
    </div>
  );
}
