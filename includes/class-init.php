<?php
/**
 * The main class used to run the plugin.
 *
 * @package EventKoi
 */

namespace EventKoi;

use EKLIB\StellarWP\Schema\Builder;
use EKLIB\StellarWP\Schema\Config;
use EKLIB\StellarWP\Schema\Register;
use EKLIB\StellarWP\DB\DB;
use EventKoi\Core\Container;
use EventKoi\Core\Tables\Orders;
use EventKoi\Core\Tables\Charges;
use EventKoi\Core\Tables\Customers;
use EventKoi\Core\Tables\Order_Notes;
use EventKoi\Core\Tables\Recurrence_Overrides;
use EventKoi\Core\Tables\Rsvps;
use EventKoi\Core\Tables\Tickets;
use EventKoi\Core\Tables\Ticket_Orders;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin Initialization Class.
 *
 * Responsible for setting up core functionality and admin components.
 */
class Init {

	/**
	 * Plugin container.
	 *
	 * @var Container
	 */
	private $container;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_core();
		$this->register_tables();

		// Load admin components if in the admin area or WP CLI.
		if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$this->init_admin();

			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				require_once EVENTKOI_PLUGIN_DIR . 'includes/cli/class-commands.php';
				\EventKoi\Cli\Commands::init();
			}
		}
	}

	/**
	 * Initialize core functionality.
	 */
	private function init_core() {
		// Include core functions.
		include_once EVENTKOI_PLUGIN_DIR . 'includes/core/core-functions.php';
		include_once EVENTKOI_PLUGIN_DIR . 'includes/core/api-functions.php';
		require_once EVENTKOI_PLUGIN_DIR . 'includes/core/i18n.php';
		require_once EVENTKOI_PLUGIN_DIR . 'includes/helpers/instance.php';
		\EventKoi\Core\register_i18n();

		// Initialize the container and set it in Config.
		$this->container = new Container();
		Config::set_container( $this->container );
		Config::set_db( DB::class );

		// Register core components.
		$this->register_components( $this->get_core_components() );
	}

	/**
	 * Register core components by instantiating the given classes.
	 *
	 * @param array $components Array of component class names.
	 */
	private function register_components( array $components ) {
		foreach ( $components as $component ) {
			new $component();
		}
	}

	/**
	 * Get the list of core components to be initialized.
	 *
	 * @return array
	 */
	private function get_core_components() {
		return array(
			\EventKoi\Core\Install::class,
			\EventKoi\Core\Permissions::class,
			\EventKoi\Core\Hooks::class,
			\EventKoi\Core\Block_Description::class,
			\EventKoi\Core\Reminder_Emails::class,
			\EventKoi\Core\Post_Types::class,
			\EventKoi\Core\Template::class,
			\EventKoi\Core\Schema::class,
			\EventKoi\Core\SEO_Compat::class,
			\EventKoi\Core\Blocks::class,
			\EventKoi\Core\Scripts::class,
			\EventKoi\Core\Shortcodes::class,
			\EventKoi\Core\QR_Checkin::class,
			\EventKoi\Core\Bindings::class,
			\EventKoi\Core\ICal::class,
			\EventKoi\Core\Orders::class,
			\EventKoi\Core\WooCommerce_Checkout::class,
			\EventKoi\Core\Ticket_Fallback::class,
			\EventKoi\API\REST::class,
			\EventKoi\Core\Pretty_Instance_URLs::class,
			\EventKoi\Core\Elementor_Widgets::class,
			\EventKoi\Core\Beaver_Modules::class,
			\EventKoi\Core\Divi_Modules::class,
			\EventKoi\Core\Divi5_Modules::class,
			\EventKoi\Core\TEC_Importer::class,
			\EventKoi\Core\ICS_Importer::class,
			\EventKoi\Core\CSV_Importer::class,
			\EventKoi\Core\AI_Access::class,
			\EventKoi\Core\URL_Importer::class,
		);
	}

	/**
	 * Initialize admin-specific components.
	 */
	private function init_admin() {
		$this->register_components( $this->get_admin_components() );
	}

	/**
	 * Get the list of admin components to be initialized.
	 *
	 * @return array
	 */
	private function get_admin_components() {
		return array(
			\EventKoi\Admin\Menus::class,
			\EventKoi\Admin\Redirects::class,
			\EventKoi\Admin\Scripts::class,
			\EventKoi\Admin\Metabox_Embed::class,
			\EventKoi\Admin\Calendar_Fields_Embed::class,
		);
	}

	/**
	 * Register custom database tables.
	 */
	private function register_tables() {
		add_action(
			'plugins_loaded',
			static function () {
				Register::tables(
					array(
						Customers::class,
						Recurrence_Overrides::class,
						Rsvps::class,
						Orders::class,
						Charges::class,
						Order_Notes::class,
						Tickets::class,
						Ticket_Orders::class,
					)
				);

				\EventKoi\Core\Activator::maybe_upgrade_rsvp_guests();
				self::guard_blog_switches();
			}
		);
	}

	/**
	 * Create the tables of a site WordPress just switched to, once that site
	 * exists. While WordPress is still adding a site to the network its own
	 * tables are missing, and checking ours then stopped the whole request.
	 *
	 * @return void
	 */
	private static function guard_blog_switches() {
		if ( ! is_multisite() ) {
			return;
		}

		$builder = Config::get_container()->get( Builder::class );
		remove_action( 'switch_blog', array( $builder, 'update_blog_tables' ) );

		add_action(
			'switch_blog',
			static function ( $new_blog, $old_blog ) use ( $builder ) {
				global $wpdb;

				if ( (int) $new_blog === (int) $old_blog ) {
					return;
				}

				// WordPress adds the address last, so a site without one is not finished.
				$suppress = $wpdb->suppress_errors();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ready = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'" );
				$wpdb->suppress_errors( $suppress );
				if ( $ready ) {
					$builder->update_blog_tables();
				}
			},
			10,
			2
		);
	}
}
