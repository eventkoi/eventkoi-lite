import { __ } from "@wordpress/i18n";

import { Box } from "@/components/box";
import { Heading } from "@/components/heading";
import { Panel } from "@/components/panel";
import { Button } from "@/components/ui/button";

export function SettingsWooCommerceLinks() {
  const adminBase =
    window?.eventkoi_params?.wc_settings_url ||
    "/wp-admin/admin.php?page=wc-settings";
  const paymentsUrl = `${adminBase}&tab=checkout`;
  const currencyUrl = `${adminBase}&tab=general`;

  return (
    <Box>
      <div className="grid w-full">
        <Panel variant="header" className="gap-1">
          <Heading level={3}>{__("WooCommerce", "eventkoi-lite")}</Heading>
          <p className="text-sm text-muted-foreground">
            {__(
              "Configure payments and currency directly in WooCommerce.",
              "eventkoi"
            )}
          </p>
        </Panel>
        <Panel className="gap-8 pt-2">
          <div className="flex flex-wrap gap-3">
            <Button asChild variant="outline">
              <a href={paymentsUrl}>{__("Set up payments", "eventkoi-lite")}</a>
            </Button>
            <Button asChild variant="outline">
              <a href={currencyUrl}>
                {__("Set up currency options", "eventkoi-lite")}
              </a>
            </Button>
          </div>
        </Panel>
      </div>
    </Box>
  );
}
